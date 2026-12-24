<?php

declare(strict_types=1);

namespace App\Backup\Contract;

interface BackupCoordinatorInterface
{
    /**
     * Encrypts a logical dump payload, uploads ciphertext + manifest to the configured destination,
     * and records metadata in backup_artifacts (never storing plaintext dumps or keys in DB).
     *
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
    ): array;

    /**
     * Downloads, verifies SHA-256 checksum & AES-256-GCM tag, and runs restore verification
     * strictly against a brand-new isolated database name (never overwriting active databases).
     *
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
    ): array;
}
