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
        $this->driver->rotatePassword($resource['role_name'], $newPassword);
        $terminated = $this->driver->terminateActiveSessions($resource['db_name'], $resource['role_name']);
        $activeAfter = $this->driver->countActiveSessions($resource['db_name'], $resource['role_name']);
        $verified = $activeAfter === 0;

        /** @var array{credential_ref_id: string, version: int} $created */
        $created = $this->transactions->transaction(function () use (
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            $terminated,
            $activeAfter,
            $verified,
        ): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $revokeFields = ['revoked_at' => Sql::expr('CURRENT_TIMESTAMP')];
            if ($verified) {
                $revokeFields['revocation_verified_at'] = Sql::expr('CURRENT_TIMESTAMP');
            }

            $this->queryBuilder->create()
                ->table('credential_refs')
                ->where('database_resource_id', '=', $databaseResourceId)
                ->where('generation', '=', $generation)
                ->whereNull('revoked_at')
                ->update($revokeFields);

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

            if ($verified) {
                $this->recordRevocationEvidence($databaseResourceId, $generation, $terminated, $activeAfter);
            }

            $this->auditLogger->record(
                id: self::uuidV4(),
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'credential.rotated',
                targetType: 'database_resource',
                targetId: $databaseResourceId,
                targetGeneration: $generation,
                outcome: $verified ? 'succeeded' : 'pending_verification',
                metadata: [
                    'resource_id' => $databaseResourceId,
                    'generation' => $generation,
                    'version' => $nextVersion,
                    'verified' => $verified,
                ],
            );

            return [
                'credential_ref_id' => $credentialRefId,
                'version' => $nextVersion,
            ];
        });

        return [
            'credential_ref_id' => $created['credential_ref_id'],
            'version' => $created['version'],
            'one_time_password' => $newPassword,
            'terminated_sessions' => $terminated,
            'active_sessions_after' => $activeAfter,
            'revocation_verified' => $verified,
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
        $this->driver->rotatePassword($resource['role_name'], $discardedSecret);
        $terminated = $this->driver->terminateActiveSessions($resource['db_name'], $resource['role_name']);
        $activeAfter = $this->driver->countActiveSessions($resource['db_name'], $resource['role_name']);
        $verified = $activeAfter === 0;

        $this->transactions->transaction(function () use (
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            $terminated,
            $activeAfter,
            $verified,
        ): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $revokeFields = ['revoked_at' => Sql::expr('CURRENT_TIMESTAMP')];
            if ($verified) {
                $revokeFields['revocation_verified_at'] = Sql::expr('CURRENT_TIMESTAMP');
            }

            $this->queryBuilder->create()
                ->table('credential_refs')
                ->where('database_resource_id', '=', $databaseResourceId)
                ->where('generation', '=', $generation)
                ->whereNull('revoked_at')
                ->update($revokeFields);

            if ($verified) {
                $this->recordRevocationEvidence($databaseResourceId, $generation, $terminated, $activeAfter);
            }

            $this->auditLogger->record(
                id: self::uuidV4(),
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'credential.revoked',
                targetType: 'database_resource',
                targetId: $databaseResourceId,
                targetGeneration: $generation,
                outcome: $verified ? 'succeeded' : 'pending_verification',
                metadata: [
                    'resource_id' => $databaseResourceId,
                    'generation' => $generation,
                    'verified' => $verified,
                ],
            );
        });

        return [
            'terminated_sessions' => $terminated,
            'active_sessions_after' => $activeAfter,
            'revocation_verified' => $verified,
        ];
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
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $row = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('db_name', 'role_name')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->first();

            if ($row === null) {
                throw ProvisioningException::projectNotFound($tenantId, $databaseResourceId);
            }

            return [
                'db_name' => (string) $row['db_name'],
                'role_name' => (string) $row['role_name'],
            ];
        });

        return $resource;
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

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
