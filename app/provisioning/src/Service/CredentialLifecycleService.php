<?php

declare(strict_types=1);

namespace App\Provisioning\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Exception\ProvisioningException;
use Marko\Core\Support\JsonEncoder;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;

class CredentialLifecycleService implements CredentialLifecycleServiceInterface
{
    private const int MAX_SESSION_POLL_ATTEMPTS = 5;

    private const int SESSION_POLL_SLEEP_US = 20000;

    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly ProvisioningDriverInterface $driver,
    ) {}

    /**
     * @return array{
     *     credential_ref_id: string,
     *     version: int,
     *     one_time_password: string,
     *     terminated_sessions: int,
     *     active_sessions_after: int,
     *     revocation_verified: bool
     * }
     */
    public function rotate(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        $resource = $this->authorizeAndLoadResource($tenantId, $principalId, $databaseResourceId, $generation);
        $newPassword = bin2hex(random_bytes(24));

        $outcome = $this->applyRotationAndTerminate($resource['db_name'], $resource['role_name'], $newPassword);

        /** @var array{credential_ref_id: string, version: int} $created */
        $created = $this->transactions->transaction(function () use (
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            $outcome,
        ): array {
            $this->lockAuthorizedResource($tenantId, $principalId, $databaseResourceId, $generation);
            $this->markPriorCredentials($databaseResourceId, $generation, $outcome['verified']);

            $maxVersion = (int) ($this->queryBuilder->create()
                ->table('credential_refs')
                ->where('database_resource_id', '=', $databaseResourceId)
                ->where('generation', '=', $generation)
                ->max('version') ?? 0);
            $nextVersion = $maxVersion + 1;
            $credentialRefId = self::uuidV4();

            $this->queryBuilder->create()
                ->table('credential_refs')
                ->insert([
                    'id' => $credentialRefId,
                    'database_resource_id' => $databaseResourceId,
                    'generation' => $generation,
                    'version' => $nextVersion,
                    'revoked_at' => null,
                    'revocation_verified_at' => null,
                ]);

            if ($outcome['verified']) {
                $this->recordRevocationEvidence($databaseResourceId, $generation, $outcome['terminated'], $outcome['active_after']);
            }

            $this->recordAudit($tenantId, $principalId, 'credential.rotated', $databaseResourceId, $generation, $outcome['verified'], $nextVersion);

            return [
                'credential_ref_id' => $credentialRefId,
                'version' => $nextVersion,
            ];
        });

        return [
            'credential_ref_id' => $created['credential_ref_id'],
            'version' => $created['version'],
            'one_time_password' => $newPassword,
            'terminated_sessions' => $outcome['terminated'],
            'active_sessions_after' => $outcome['active_after'],
            'revocation_verified' => $outcome['verified'],
        ];
    }

    /**
     * @return array{
     *     terminated_sessions: int,
     *     active_sessions_after: int,
     *     revocation_verified: bool
     * }
     */
    public function revoke(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        $resource = $this->authorizeAndLoadResource($tenantId, $principalId, $databaseResourceId, $generation);

        // Rotate to a discarded CSPRNG secret so existing credentials can never reconnect.
        $discardedSecret = bin2hex(random_bytes(24));
        $outcome = $this->applyRotationAndTerminate($resource['db_name'], $resource['role_name'], $discardedSecret);

        $this->transactions->transaction(function () use (
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            $outcome,
        ): void {
            $this->lockAuthorizedResource($tenantId, $principalId, $databaseResourceId, $generation);
            $this->markPriorCredentials($databaseResourceId, $generation, $outcome['verified']);

            if ($outcome['verified']) {
                $this->recordRevocationEvidence($databaseResourceId, $generation, $outcome['terminated'], $outcome['active_after']);
            }

            $this->recordAudit($tenantId, $principalId, 'credential.revoked', $databaseResourceId, $generation, $outcome['verified'], null);
        });

        return [
            'terminated_sessions' => $outcome['terminated'],
            'active_sessions_after' => $outcome['active_after'],
            'revocation_verified' => $outcome['verified'],
        ];
    }

    /**
     * @return array{terminated: int, active_after: int, verified: bool}
     */
    private function applyRotationAndTerminate(string $dbName, string $roleName, string $password): array
    {
        $this->driver->rotatePassword($roleName, $password);
        $terminated = $this->driver->terminateActiveSessions($dbName, $roleName);

        // pg_terminate_backend() signals asynchronously; poll briefly for backends to exit.
        $activeAfter = $this->driver->countActiveSessions($dbName, $roleName);
        for ($attempt = 1; $activeAfter > 0 && $attempt < self::MAX_SESSION_POLL_ATTEMPTS; $attempt++) {
            usleep(self::SESSION_POLL_SLEEP_US);
            $activeAfter = $this->driver->countActiveSessions($dbName, $roleName);
        }

        return [
            'terminated' => $terminated,
            'active_after' => $activeAfter,
            'verified' => $activeAfter === 0,
        ];
    }

    private function markPriorCredentials(string $databaseResourceId, int $generation, bool $verified): void
    {
        $this->queryBuilder->create()
            ->table('credential_refs')
            ->where('database_resource_id', '=', $databaseResourceId)
            ->where('generation', '=', $generation)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => Sql::expr('CURRENT_TIMESTAMP')]);

        if ($verified) {
            // Backfill revocation_verified_at on all revoked-but-unverified rows once zero sessions are confirmed.
            $this->queryBuilder->create()
                ->table('credential_refs')
                ->where('database_resource_id', '=', $databaseResourceId)
                ->where('generation', '=', $generation)
                ->whereNotNull('revoked_at')
                ->whereNull('revocation_verified_at')
                ->update(['revocation_verified_at' => Sql::expr('CURRENT_TIMESTAMP')]);
        }
    }

    /**
     * @return array{db_name: string, role_name: string}
     */
    private function authorizeAndLoadResource(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        /** @var array{db_name: string, role_name: string} $resource */
        $resource = $this->transactions->transaction(function () use ($tenantId, $principalId, $databaseResourceId, $generation): array {
            return $this->lockAuthorizedResource($tenantId, $principalId, $databaseResourceId, $generation);
        });

        return $resource;
    }

    /**
     * @return array{db_name: string, role_name: string}
     */
    private function lockAuthorizedResource(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        $this->membershipChecker->assertMembership($principalId, $tenantId);

        $row = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('db_name', 'role_name')
            ->where('id', '=', $databaseResourceId)
            ->where('tenant_id', '=', $tenantId)
            ->where('generation', '=', $generation)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            throw ProvisioningException::databaseResourceNotFound($tenantId, $databaseResourceId, $generation);
        }

        return [
            'db_name' => (string) $row['db_name'],
            'role_name' => (string) $row['role_name'],
        ];
    }

    private function recordRevocationEvidence(
        string $databaseResourceId,
        int $generation,
        int $terminated,
        int $activeAfter,
    ): void {
        $this->queryBuilder->create()
            ->table('outcome_evidences')
            ->insert([
                'id' => self::uuidV4(),
                'operation_intent_id' => null,
                'database_resource_id' => $databaseResourceId,
                'generation' => $generation,
                'evidence_type' => EvidenceType::RevocationVerified,
                'summary_json' => JsonEncoder::encode([
                    'terminated_sessions' => $terminated,
                    'active_sessions_after' => $activeAfter,
                ]),
            ]);
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $action,
        string $databaseResourceId,
        int $generation,
        bool $verified,
        ?int $version,
    ): void {
        $metadata = [
            'resource_id' => $databaseResourceId,
            'generation' => $generation,
            'verified' => $verified,
        ];
        if ($version !== null) {
            $metadata['version'] = $version;
        }

        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'database_resource',
            targetId: $databaseResourceId,
            targetGeneration: $generation,
            outcome: $verified ? 'succeeded' : 'pending_verification',
            metadata: $metadata,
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
