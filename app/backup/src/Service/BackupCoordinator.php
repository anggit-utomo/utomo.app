<?php

declare(strict_types=1);

namespace App\Backup\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Backup\Contract\BackupCoordinatorInterface;
use App\Backup\Contract\BackupDestinationInterface;
use App\Backup\Contract\BackupEnvelopeInterface;
use App\Backup\Enum\BackupStatus;
use App\Backup\Exception\BackupException;
use App\Provisioning\Enum\DatabaseResourceStatus;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;
use Throwable;

class BackupCoordinator implements BackupCoordinatorInterface
{
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly BackupEnvelopeInterface $envelope,
        private readonly BackupDestinationInterface $destination,
        private readonly string $prefix = 'backups',
    ) {}

    /**
     * @return array{
     *     backup_id: string,
     *     object_key: string,
     *     destination: string,
     *     key_version: string,
     *     ciphertext_sha256: string,
     *     byte_size: int,
     *     status: string
     * }
     */
    public function createEncryptedBackup(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $rawDumpBytes,
    ): array {
        $this->transactions->transaction(function () use ($tenantId, $principalId, $databaseResourceId, $generation): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $resource = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'status')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->first();

            if ($resource === null) {
                throw BackupException::notFound('Database resource', $databaseResourceId, $tenantId);
            }

            if ((string) $resource['status'] === DatabaseResourceStatus::Deleted->value) {
                throw BackupException::resourceDeleted($databaseResourceId);
            }
        });

        $backupId = self::uuidV4();
        $aad = $this->buildAad($tenantId, $databaseResourceId, $generation);
        $sealed = $this->envelope->encrypt($rawDumpBytes, $aad);

        $objectKey = sprintf(
            '%s/%s/%s/g%d/%s.dump.enc',
            trim($this->prefix, '/'),
            $tenantId,
            $databaseResourceId,
            $generation,
            $backupId,
        );

        $manifest = [
            'backup_id' => $backupId,
            'tenant_id' => $tenantId,
            'database_resource_id' => $databaseResourceId,
            'generation' => $generation,
            'key_version' => $sealed['key_version'],
            'iv' => $sealed['iv'],
            'tag' => $sealed['tag'],
            'ciphertext_sha256' => $sealed['ciphertext_sha256'],
            'byte_size' => $sealed['byte_size'],
        ];

        $this->destination->put($objectKey, $sealed['ciphertext'], $manifest);

        try {
            $this->transactions->transaction(function () use ($backupId, $tenantId, $principalId, $databaseResourceId, $generation, $objectKey, $sealed): void {
                $this->membershipChecker->assertMembership($principalId, $tenantId);

                $resource = $this->queryBuilder->create()
                    ->table('database_resources')
                    ->select('id', 'status')
                    ->where('id', '=', $databaseResourceId)
                    ->where('tenant_id', '=', $tenantId)
                    ->where('generation', '=', $generation)
                    ->lockForUpdate()
                    ->first();

                if ($resource === null) {
                    throw BackupException::notFound('Database resource', $databaseResourceId, $tenantId);
                }

                if ((string) $resource['status'] === DatabaseResourceStatus::Deleted->value) {
                    throw BackupException::resourceDeleted($databaseResourceId);
                }

                $this->queryBuilder->create()
                    ->table('backup_artifacts')
                    ->insert([
                        'id' => $backupId,
                        'tenant_id' => $tenantId,
                        'database_resource_id' => $databaseResourceId,
                        'generation' => $generation,
                        'key_version' => $sealed['key_version'],
                        'destination' => $this->destination->name(),
                        'object_key' => $objectKey,
                        'ciphertext_sha256' => $sealed['ciphertext_sha256'],
                        'byte_size' => $sealed['byte_size'],
                        'status' => BackupStatus::Uploaded,
                    ]);

                $this->recordAudit($tenantId, $principalId, 'backup.created', $databaseResourceId, $generation, BackupStatus::Uploaded->value);
            });
        } catch (Throwable $exception) {
            $this->bestEffortCleanup($objectKey);
            throw $exception;
        }

        return [
            'backup_id' => $backupId,
            'object_key' => $objectKey,
            'destination' => $this->destination->name(),
            'key_version' => $sealed['key_version'],
            'ciphertext_sha256' => $sealed['ciphertext_sha256'],
            'byte_size' => $sealed['byte_size'],
            'status' => BackupStatus::Uploaded->value,
        ];
    }

    /**
     * @param callable(string $plaintextDump, string $isolatedTargetDbName): bool $restoreRunner
     * @return array{
     *     backup_id: string,
     *     isolated_target_db: string,
     *     status: string,
     *     restored_verified: bool
     * }
     */
    public function verifyIsolatedRestore(
        string $tenantId,
        string $principalId,
        string $backupArtifactId,
        callable $restoreRunner,
    ): array {
        /** @var array{id: string, database_resource_id: string, generation: int, key_version: string, object_key: string, ciphertext_sha256: string} $artifact */
        $artifact = $this->transactions->transaction(function () use ($tenantId, $principalId, $backupArtifactId): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $row = $this->queryBuilder->create()
                ->table('backup_artifacts')
                ->select('id', 'database_resource_id', 'generation', 'key_version', 'object_key', 'ciphertext_sha256')
                ->where('id', '=', $backupArtifactId)
                ->where('tenant_id', '=', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw BackupException::notFound('Backup artifact', $backupArtifactId, $tenantId);
            }

            return [
                'id' => (string) $row['id'],
                'database_resource_id' => (string) $row['database_resource_id'],
                'generation' => (int) $row['generation'],
                'key_version' => (string) $row['key_version'],
                'object_key' => (string) $row['object_key'],
                'ciphertext_sha256' => (string) $row['ciphertext_sha256'],
            ];
        });

        $downloaded = $this->destination->get($artifact['object_key']);
        $manifest = $downloaded['manifest'];
        $this->assertManifestMatches($manifest, $tenantId, $artifact);

        $aad = $this->buildAad($tenantId, $artifact['database_resource_id'], $artifact['generation']);

        $plaintextDump = $this->envelope->decrypt(
            ciphertext: $downloaded['ciphertext'],
            ivBase64: (string) ($manifest['iv'] ?? ''),
            tagBase64: (string) ($manifest['tag'] ?? ''),
            expectedSha256: $artifact['ciphertext_sha256'],
            aad: $aad,
        );

        // Always restore into a unique isolated database name — never overwrite an active tenant DB or collide on re-run.
        $isolatedTargetDb = sprintf(
            'utomo_restore_%s_%s',
            substr(str_replace('-', '', $backupArtifactId), 0, 8),
            bin2hex(random_bytes(3)),
        );
        $restoredOk = $restoreRunner($plaintextDump, $isolatedTargetDb);

        if (!$restoredOk) {
            throw BackupException::destinationFailure('restore_verify', 'Isolated restore verification returned false.');
        }

        $this->transactions->transaction(function () use ($tenantId, $principalId, $artifact): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $affected = $this->queryBuilder->create()
                ->table('backup_artifacts')
                ->where('id', '=', $artifact['id'])
                ->where('tenant_id', '=', $tenantId)
                ->where('status', '!=', BackupStatus::Failed)
                ->update([
                    'status' => BackupStatus::RestoredVerified,
                    'restored_verified_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            if ($affected === 0) {
                throw BackupException::destinationFailure('restore_verify', 'Backup artifact status could not be updated to restored_verified.');
            }

            $this->recordAudit(
                $tenantId,
                $principalId,
                'backup.restore_verified',
                $artifact['database_resource_id'],
                $artifact['generation'],
                BackupStatus::RestoredVerified->value,
            );
        });

        return [
            'backup_id' => $artifact['id'],
            'isolated_target_db' => $isolatedTargetDb,
            'status' => BackupStatus::RestoredVerified->value,
            'restored_verified' => true,
        ];
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array{id: string, database_resource_id: string, generation: int, key_version: string, object_key: string, ciphertext_sha256: string} $artifact
     */
    private function assertManifestMatches(array $manifest, string $tenantId, array $artifact): void
    {
        $checks = [
            'backup_id' => [$manifest['backup_id'] ?? null, $artifact['id']],
            'tenant_id' => [$manifest['tenant_id'] ?? null, $tenantId],
            'database_resource_id' => [$manifest['database_resource_id'] ?? null, $artifact['database_resource_id']],
            'generation' => [$manifest['generation'] ?? null, $artifact['generation']],
            'key_version' => [$manifest['key_version'] ?? null, $artifact['key_version']],
            'ciphertext_sha256' => [
                is_string($manifest['ciphertext_sha256'] ?? null) ? strtolower($manifest['ciphertext_sha256']) : null,
                strtolower($artifact['ciphertext_sha256']),
            ],
        ];

        foreach ($checks as $field => [$actual, $expected]) {
            if ($actual !== $expected) {
                throw BackupException::manifestMismatch($field);
            }
        }
    }

    private function bestEffortCleanup(string $objectKey): void
    {
        try {
            $this->destination->delete($objectKey);
        } catch (Throwable) {
            // Preserve the original database failure exception.
        }
    }

    private function buildAad(string $tenantId, string $databaseResourceId, int $generation): string
    {
        return sprintf('%s:%s:%d', $tenantId, $databaseResourceId, $generation);
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $action,
        string $resourceId,
        int $generation,
        string $status,
    ): void {
        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'backup_artifact',
            targetId: $resourceId,
            targetGeneration: $generation,
            outcome: 'succeeded',
            metadata: [
                'resource_id' => $resourceId,
                'generation' => $generation,
                'status' => $status,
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
