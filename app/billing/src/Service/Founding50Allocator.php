<?php

declare(strict_types=1);

namespace App\Billing\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Billing\Contract\Founding50AllocatorInterface;
use App\Billing\Enum\AllocationStatus;
use App\Billing\Exception\Founding50Exception;
use DateTimeImmutable;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\TransactionInterface;

class Founding50Allocator implements Founding50AllocatorInterface
{
    private const int MAX_SLOTS = 50;
    private const int ADVISORY_LOCK_KEY = 50050;

    public function __construct(
        private readonly ConnectionInterface $connection,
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
        $this->membershipChecker->assertMembership($principalId, $tenantId);

        /** @var array{id: string, principal_id: string, tenant_id: string, slot_number: int, status: string, benefit_started_at: ?string, benefit_expires_at: ?string, consented_at: string} $result */
        $result = $this->transactions->transaction(function () use ($allocationId, $principalId, $tenantId, $consentedAt): array {
            // Serialize slot assignment across concurrent transactions.
            $this->connection->query('SELECT pg_advisory_xact_lock(:key)', ['key' => self::ADVISORY_LOCK_KEY]);

            $principalRows = $this->connection->query(
                'SELECT "email_verified_at" FROM "principals" WHERE "id" = :id LIMIT 1',
                ['id' => $principalId],
            );

            if ($principalRows === [] || $principalRows[0]['email_verified_at'] === null) {
                throw Founding50Exception::emailNotVerified($principalId);
            }

            $existing = $this->connection->query(
                'SELECT "id" FROM "founding50_allocations" WHERE "principal_id" = :principal_id LIMIT 1',
                ['principal_id' => $principalId],
            );

            if ($existing !== []) {
                throw Founding50Exception::alreadyClaimed($principalId);
            }

            $maxSlotRows = $this->connection->query(
                'SELECT COALESCE(MAX("slot_number"), 0) AS max_slot FROM "founding50_allocations"',
            );
            $nextSlot = ((int) ($maxSlotRows[0]['max_slot'] ?? 0)) + 1;

            if ($nextSlot > self::MAX_SLOTS) {
                throw Founding50Exception::slotsExhausted();
            }

            $consentedIso = $consentedAt->format(DATE_ATOM);

            $this->connection->execute(
                'INSERT INTO "founding50_allocations" ("id", "principal_id", "tenant_id", "slot_number", "benefit_started_at", "benefit_expires_at", "status", "consented_at") '
                . 'VALUES (:id, :principal_id, :tenant_id, :slot_number, NULL, NULL, :status, :consented_at)',
                [
                    'id' => $allocationId,
                    'principal_id' => $principalId,
                    'tenant_id' => $tenantId,
                    'slot_number' => $nextSlot,
                    'status' => AllocationStatus::Reserved->value,
                    'consented_at' => $consentedIso,
                ],
            );

            $this->auditLogger->record(
                id: self::uuidV4(),
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'founding50.claimed',
                targetType: 'founding50_allocation',
                targetId: $allocationId,
                targetGeneration: null,
                outcome: 'succeeded',
                metadata: [
                    'slot_number' => $nextSlot,
                    'status' => AllocationStatus::Reserved->value,
                ],
            );

            return [
                'id' => $allocationId,
                'principal_id' => $principalId,
                'tenant_id' => $tenantId,
                'slot_number' => $nextSlot,
                'status' => AllocationStatus::Reserved->value,
                'benefit_started_at' => null,
                'benefit_expires_at' => null,
                'consented_at' => $consentedIso,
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
        $this->membershipChecker->assertMembership($principalId, $tenantId);

        /** @var array{id: string, principal_id: string, tenant_id: string, slot_number: int, status: string, benefit_started_at: string, benefit_expires_at: string, consented_at: string} $result */
        $result = $this->transactions->transaction(function () use ($principalId, $tenantId, $databaseResourceId, $generation): array {
            $allocationRows = $this->connection->query(
                'SELECT "id", "principal_id", "tenant_id", "slot_number", "status", "benefit_started_at", "consented_at" '
                . 'FROM "founding50_allocations" WHERE "principal_id" = :principal_id FOR UPDATE',
                ['principal_id' => $principalId],
            );

            if ($allocationRows === []) {
                throw Founding50Exception::allocationNotFound($principalId);
            }

            $allocation = $allocationRows[0];
            if ($allocation['benefit_started_at'] !== null || (string) $allocation['status'] !== AllocationStatus::Reserved->value) {
                throw Founding50Exception::alreadyStarted($principalId);
            }

            $verifiedRows = $this->connection->query(
                'SELECT 1 FROM "database_resources" dr '
                . 'INNER JOIN "outcome_evidences" oe '
                . 'ON oe."database_resource_id" = dr."id" AND oe."generation" = dr."generation" '
                . 'WHERE dr."id" = :resource_id AND dr."tenant_id" = :tenant_id AND dr."generation" = :generation '
                . 'AND dr."status" = :ready_status AND oe."evidence_type" = :evidence_type LIMIT 1',
                [
                    'resource_id' => $databaseResourceId,
                    'tenant_id' => $tenantId,
                    'generation' => $generation,
                    'ready_status' => 'ready',
                    'evidence_type' => 'provision_verified',
                ],
            );

            if ($verifiedRows === []) {
                throw Founding50Exception::noVerifiedUsableDatabase($tenantId, $databaseResourceId, $generation);
            }

            $updatedRows = $this->connection->query(
                'UPDATE "founding50_allocations" '
                . 'SET "status" = :status, '
                . '"benefit_started_at" = CURRENT_TIMESTAMP, '
                . '"benefit_expires_at" = CURRENT_TIMESTAMP + INTERVAL \'6 months\' '
                . 'WHERE "id" = :id '
                . 'RETURNING "id", "principal_id", "tenant_id", "slot_number", "status", "benefit_started_at", "benefit_expires_at", "consented_at"',
                [
                    'id' => (string) $allocation['id'],
                    'status' => AllocationStatus::Active->value,
                ],
            );

            $row = $updatedRows[0];

            $this->auditLogger->record(
                id: self::uuidV4(),
                tenantId: (string) $row['tenant_id'],
                principalId: $principalId,
                action: 'founding50.benefit_started',
                targetType: 'founding50_allocation',
                targetId: (string) $row['id'],
                targetGeneration: $generation,
                outcome: 'succeeded',
                metadata: [
                    'slot_number' => (int) $row['slot_number'],
                    'status' => AllocationStatus::Active->value,
                    'resource_id' => $databaseResourceId,
                ],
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
            $expiredRows = $this->connection->query(
                'UPDATE "founding50_allocations" '
                . 'SET "status" = :expired_status '
                . 'WHERE "status" = :active_status AND "benefit_expires_at" <= CURRENT_TIMESTAMP '
                . 'RETURNING "id", "tenant_id", "principal_id", "slot_number"',
                [
                    'expired_status' => AllocationStatus::ExpiredGrace->value,
                    'active_status' => AllocationStatus::Active->value,
                ],
            );

            foreach ($expiredRows as $row) {
                $this->auditLogger->record(
                    id: self::uuidV4(),
                    tenantId: (string) $row['tenant_id'],
                    principalId: (string) $row['principal_id'],
                    action: 'founding50.expired_grace',
                    targetType: 'founding50_allocation',
                    targetId: (string) $row['id'],
                    targetGeneration: null,
                    outcome: 'succeeded',
                    metadata: [
                        'slot_number' => (int) $row['slot_number'],
                        'status' => AllocationStatus::ExpiredGrace->value,
                    ],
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
        $rows = $this->connection->query(
            'SELECT "id", "principal_id", "tenant_id", "slot_number", "status", "benefit_started_at", "benefit_expires_at", "consented_at", "created_at" '
            . 'FROM "founding50_allocations" WHERE "principal_id" = :principal_id LIMIT 1',
            ['principal_id' => $principalId],
        );

        return $rows[0] ?? null;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
