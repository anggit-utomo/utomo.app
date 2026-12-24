<?php

declare(strict_types=1);

namespace App\Billing\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Billing\Contract\Founding50AllocatorInterface;
use App\Billing\Enum\AllocationStatus;
use App\Billing\Exception\Founding50Exception;
use DateTimeImmutable;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\QueryBuilderInterface;
use Marko\Database\Query\Sql;

class Founding50Allocator implements Founding50AllocatorInterface
{
    private const int MAX_SLOTS = 50;

    // Advisory lock key namespace: 50000 (billing) + 50 (Founding 50 slot allocation).
    private const int ADVISORY_LOCK_KEY = 50050;

    private const string READY_STATUS = 'ready';

    private const string PROVISION_VERIFIED_EVIDENCE = 'provision_verified';

    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly AuditLoggerInterface $auditLogger,
    ) {}

    /**
     * @return array{
     *     id: string,
     *     principal_id: string,
     *     tenant_id: string,
     *     slot_number: int,
     *     status: string,
     *     benefit_started_at: ?string,
     *     benefit_expires_at: ?string,
     *     consented_at: string
     * }
     */
    public function claim(
        string $allocationId,
        string $principalId,
        string $tenantId,
        DateTimeImmutable $consentedAt,
    ): array {
        /** @var array{id: string, principal_id: string, tenant_id: string, slot_number: int, status: string, benefit_started_at: ?string, benefit_expires_at: ?string, consented_at: string} $result */
        $result = $this->transactions->transaction(function () use ($allocationId, $principalId, $tenantId, $consentedAt): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            // Serialize slot assignment across concurrent transactions (PostgreSQL-only advisory lock).
            $this->queryBuilder->create()->raw('SELECT pg_advisory_xact_lock(?)', [self::ADVISORY_LOCK_KEY]);

            $principal = $this->queryBuilder->create()
                ->table('principals')
                ->select('email_verified_at')
                ->where('id', '=', $principalId)
                ->first();

            if ($principal === null || $principal['email_verified_at'] === null) {
                throw Founding50Exception::emailNotVerified($principalId);
            }

            $existing = $this->queryBuilder->create()
                ->table('founding50_allocations')
                ->select('id')
                ->where('principal_id', '=', $principalId)
                ->first();

            if ($existing !== null) {
                throw Founding50Exception::alreadyClaimed($principalId);
            }

            $maxSlot = (int) ($this->queryBuilder->create()
                ->table('founding50_allocations')
                ->max('slot_number') ?? 0);
            $nextSlot = $maxSlot + 1;

            if ($nextSlot > self::MAX_SLOTS) {
                throw Founding50Exception::slotsExhausted();
            }

            $this->queryBuilder->create()
                ->table('founding50_allocations')
                ->insert([
                    'id' => $allocationId,
                    'principal_id' => $principalId,
                    'tenant_id' => $tenantId,
                    'slot_number' => $nextSlot,
                    'benefit_started_at' => null,
                    'benefit_expires_at' => null,
                    'status' => AllocationStatus::Reserved,
                    'consented_at' => $consentedAt,
                ]);

            $this->recordAudit(
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'founding50.claimed',
                allocationId: $allocationId,
                generation: null,
                slotNumber: $nextSlot,
                status: AllocationStatus::Reserved,
            );

            return [
                'id' => $allocationId,
                'principal_id' => $principalId,
                'tenant_id' => $tenantId,
                'slot_number' => $nextSlot,
                'status' => AllocationStatus::Reserved->value,
                'benefit_started_at' => null,
                'benefit_expires_at' => null,
                'consented_at' => $consentedAt->format(DATE_ATOM),
            ];
        });

        return $result;
    }

    /**
     * @return array{
     *     id: string,
     *     principal_id: string,
     *     tenant_id: string,
     *     slot_number: int,
     *     status: string,
     *     benefit_started_at: string,
     *     benefit_expires_at: string,
     *     consented_at: string
     * }
     */
    public function startBenefitOnFirstVerifiedDatabase(
        string $principalId,
        string $tenantId,
        string $databaseResourceId,
        int $generation,
    ): array {
        /** @var array{id: string, principal_id: string, tenant_id: string, slot_number: int, status: string, benefit_started_at: string, benefit_expires_at: string, consented_at: string} $result */
        $result = $this->transactions->transaction(function () use ($principalId, $tenantId, $databaseResourceId, $generation): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $allocation = $this->queryBuilder->create()
                ->table('founding50_allocations')
                ->select('id', 'principal_id', 'tenant_id', 'slot_number', 'status', 'benefit_started_at', 'consented_at')
                ->where('principal_id', '=', $principalId)
                ->lockForUpdate()
                ->first();

            if ($allocation === null) {
                throw Founding50Exception::allocationNotFound($principalId);
            }

            if ((string) $allocation['tenant_id'] !== $tenantId) {
                throw Founding50Exception::tenantMismatch($principalId, (string) $allocation['tenant_id'], $tenantId);
            }

            if ($allocation['benefit_started_at'] !== null || (string) $allocation['status'] !== AllocationStatus::Reserved->value) {
                throw Founding50Exception::alreadyStarted($principalId);
            }

            $verified = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->where('status', '=', self::READY_STATUS)
                ->whereExists(function (QueryBuilderInterface $sub) use ($databaseResourceId, $generation): void {
                    $sub->table('outcome_evidences')
                        ->select('id')
                        ->where('database_resource_id', '=', $databaseResourceId)
                        ->where('generation', '=', $generation)
                        ->where('evidence_type', '=', self::PROVISION_VERIFIED_EVIDENCE);
                })
                ->first();

            if ($verified === null) {
                throw Founding50Exception::noVerifiedUsableDatabase($tenantId, $databaseResourceId, $generation);
            }

            $updatedRows = $this->queryBuilder->create()
                ->table('founding50_allocations')
                ->where('id', '=', (string) $allocation['id'])
                ->where('status', '=', AllocationStatus::Reserved)
                ->updateReturning(
                    [
                        'status' => AllocationStatus::Active,
                        'benefit_started_at' => Sql::expr('CURRENT_TIMESTAMP'),
                        'benefit_expires_at' => Sql::expr("CURRENT_TIMESTAMP + INTERVAL '6 months'"),
                    ],
                    ['id', 'principal_id', 'tenant_id', 'slot_number', 'status', 'benefit_started_at', 'benefit_expires_at', 'consented_at'],
                );

            if ($updatedRows === []) {
                throw Founding50Exception::alreadyStarted($principalId);
            }

            $row = $updatedRows[0];

            $this->recordAudit(
                tenantId: (string) $row['tenant_id'],
                principalId: $principalId,
                action: 'founding50.benefit_started',
                allocationId: (string) $row['id'],
                generation: $generation,
                slotNumber: (int) $row['slot_number'],
                status: AllocationStatus::Active,
                extraMetadata: ['resource_id' => $databaseResourceId],
            );

            return [
                'id' => (string) $row['id'],
                'principal_id' => (string) $row['principal_id'],
                'tenant_id' => (string) $row['tenant_id'],
                'slot_number' => (int) $row['slot_number'],
                'status' => (string) $row['status'],
                'benefit_started_at' => (string) $row['benefit_started_at'],
                'benefit_expires_at' => (string) $row['benefit_expires_at'],
                'consented_at' => (string) $row['consented_at'],
            ];
        });

        return $result;
    }

    public function expireDueBenefits(): int
    {
        /** @var int $count */
        $count = $this->transactions->transaction(function (): int {
            $expiredRows = $this->queryBuilder->create()
                ->table('founding50_allocations')
                ->where('status', '=', AllocationStatus::Active)
                ->whereRaw('"benefit_expires_at" <= CURRENT_TIMESTAMP')
                ->updateReturning(
                    ['status' => AllocationStatus::ExpiredGrace],
                    ['id', 'tenant_id', 'principal_id', 'slot_number'],
                );

            foreach ($expiredRows as $row) {
                $this->recordAudit(
                    tenantId: (string) $row['tenant_id'],
                    principalId: (string) $row['principal_id'],
                    action: 'founding50.expired_grace',
                    allocationId: (string) $row['id'],
                    generation: null,
                    slotNumber: (int) $row['slot_number'],
                    status: AllocationStatus::ExpiredGrace,
                );
            }

            return count($expiredRows);
        });

        return $count;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForPrincipal(string $principalId): ?array
    {
        return $this->queryBuilder->create()
            ->table('founding50_allocations')
            ->select('id', 'principal_id', 'tenant_id', 'slot_number', 'status', 'benefit_started_at', 'benefit_expires_at', 'consented_at', 'created_at')
            ->where('principal_id', '=', $principalId)
            ->first();
    }

    /**
     * @param array<string, string|int|bool|null> $extraMetadata
     */
    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $action,
        string $allocationId,
        ?int $generation,
        int $slotNumber,
        AllocationStatus $status,
        array $extraMetadata = [],
    ): void {
        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'founding50_allocation',
            targetId: $allocationId,
            targetGeneration: $generation,
            outcome: 'succeeded',
            metadata: [
                'slot_number' => $slotNumber,
                'status' => $status->value,
                ...$extraMetadata,
            ],
        );
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
