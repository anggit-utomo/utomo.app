<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Backup\Driver\S3BackupDestination;
use App\Backup\Enum\BackupStatus;
use App\Backup\Exception\BackupException;
use App\Backup\Service\AesGcmBackupEnvelope;
use App\Backup\Service\BackupCoordinator;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Filesystem\Contracts\DirectoryListingInterface;
use Marko\Filesystem\Contracts\FilesystemInterface;
use Marko\Filesystem\Values\FileInfo;

function inMemoryFilesystem(): FilesystemInterface
{
    return new class implements FilesystemInterface {
        /** @var array<string, string> */
        private array $files = [];

        public function exists(string $path): bool
        {
            return array_key_exists($path, $this->files);
        }

        public function isFile(string $path): bool
        {
            return array_key_exists($path, $this->files);
        }

        public function isDirectory(string $path): bool
        {
            return false;
        }

        public function info(string $path): FileInfo
        {
            throw UnsupportedFeatureException::forDriver('info', 'in-memory-fs', 'Use read()/exists().');
        }

        public function read(string $path): string
        {
            if (!array_key_exists($path, $this->files)) {
                throw new RuntimeException('File not found: ' . $path);
            }

            return $this->files[$path];
        }

        public function readStream(string $path): mixed
        {
            throw UnsupportedFeatureException::forDriver('readStream', 'in-memory-fs', 'Use read().');
        }

        public function write(string $path, string $contents, array $options = []): bool
        {
            $this->files[$path] = $contents;

            return true;
        }

        public function writeStream(string $path, mixed $resource, array $options = []): bool
        {
            throw UnsupportedFeatureException::forDriver('writeStream', 'in-memory-fs', 'Use write().');
        }

        public function append(string $path, string $contents): bool
        {
            $this->files[$path] = ($this->files[$path] ?? '') . $contents;

            return true;
        }

        public function delete(string $path): bool
        {
            unset($this->files[$path]);

            return true;
        }

        public function copy(string $source, string $destination): bool
        {
            $this->files[$destination] = $this->read($source);

            return true;
        }

        public function move(string $source, string $destination): bool
        {
            $this->copy($source, $destination);

            return $this->delete($source);
        }

        public function size(string $path): int
        {
            return strlen($this->read($path));
        }

        public function lastModified(string $path): int
        {
            return time();
        }

        public function mimeType(string $path): string
        {
            return 'application/octet-stream';
        }

        public function listDirectory(string $path = '/'): DirectoryListingInterface
        {
            throw UnsupportedFeatureException::forDriver('listDirectory', 'in-memory-fs', 'Not used in backup test.');
        }

        public function makeDirectory(string $path): bool
        {
            return true;
        }

        public function deleteDirectory(string $path): bool
        {
            return true;
        }

        public function setVisibility(string $path, string $visibility): bool
        {
            return true;
        }

        public function visibility(string $path): string
        {
            return 'private';
        }
    };
}

function backupNoopDriver(): ProvisioningDriverInterface
{
    return new class implements ProvisioningDriverInterface {
        public function provision(string $dbName, string $roleName, string $password): void {}

        public function verifyConnectivity(string $dbName, string $roleName, string $password): bool
        {
            return true;
        }

        public function rotatePassword(string $roleName, string $newPassword): void {}

        public function terminateActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function countActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function setLoginEnabled(string $roleName, bool $enabled): void {}

        public function resourceExistsInCatalog(string $dbName, string $roleName): array
        {
            return ['database_exists' => false, 'role_exists' => false];
        }

        public function deprovision(string $dbName, string $roleName): void {}
    };
}

it('uploads encrypted backup + manifest via S3BackupDestination, verifies isolated restore, blocks cross-tenant access, and rejects tampering', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $provisioning = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, backupNoopDriver());

        $fs = inMemoryFilesystem();
        $destination = new S3BackupDestination($fs);
        $envelope = new AesGcmBackupEnvelope(base64_encode(random_bytes(32)), 'v1');
        $backups = new BackupCoordinator($qb, $conn, $tenancy, $audit, $envelope, $destination);

        $tenantA = $signup->signup('ba@utomo.test', 'very-strong-pass-111', 'Backup A');
        $tenantB = $signup->signup('bb@utomo.test', 'very-strong-pass-222', 'Backup B');

        $accepted = $provisioning->acceptProvisionRequest(
            $tenantA['tenant_id'],
            $tenantA['project_id'],
            $tenantA['principal_id'],
            'backup-db',
            'idem-key-backup',
        );
        $provisioning->executeProvisionIntent($accepted['intent_id']);

        $rawDump = 'PGDMP-secret-tenant-dump-payload';
        $created = $backups->createEncryptedBackup(
            $tenantA['tenant_id'],
            $tenantA['principal_id'],
            $accepted['database_resource_id'],
            1,
            $rawDump,
        );

        expect($created['destination'])->toBe('s3');
        expect($created['status'])->toBe(BackupStatus::Uploaded->value);
        expect($destination->exists($created['object_key']))->toBeTrue();

        // Ciphertext stored in object storage must NOT contain plaintext dump
        expect($fs->read($created['object_key']))->not->toContain($rawDump);

        // Tenant B cannot restore Tenant A's backup (existence hidden across tenants)
        expect(fn () => $backups->verifyIsolatedRestore(
            $tenantB['tenant_id'],
            $tenantB['principal_id'],
            $created['backup_id'],
            fn (string $dump, string $targetDb): bool => true,
        ))->toThrow(BackupException::class, 'not found in the specified tenant');

        // Isolated restore targets a brand-new unique utomo_restore_* database name each run
        $restoredDb = null;
        $restoredDump = null;
        $verified = $backups->verifyIsolatedRestore(
            $tenantA['tenant_id'],
            $tenantA['principal_id'],
            $created['backup_id'],
            function (string $dump, string $targetDb) use (&$restoredDb, &$restoredDump): bool {
                $restoredDb = $targetDb;
                $restoredDump = $dump;

                return true;
            },
        );

        $verifiedSecond = $backups->verifyIsolatedRestore(
            $tenantA['tenant_id'],
            $tenantA['principal_id'],
            $created['backup_id'],
            fn (string $dump, string $targetDb): bool => true,
        );

        expect($verified['restored_verified'])->toBeTrue();
        expect($verified['status'])->toBe(BackupStatus::RestoredVerified->value);
        expect($restoredDb)->toStartWith('utomo_restore_');
        expect($verifiedSecond['isolated_target_db'])->not->toBe($verified['isolated_target_db']);
        expect($restoredDump)->toBe($rawDump);

        // Tampered manifest metadata fails integrity check before decryption
        $manifestKey = $created['object_key'] . '.manifest.json';
        $originalManifest = $fs->read($manifestKey);
        $tamperedManifest = json_decode($originalManifest, true, 512, JSON_THROW_ON_ERROR);
        $tamperedManifest['generation'] = 999;
        $fs->write($manifestKey, json_encode($tamperedManifest, JSON_THROW_ON_ERROR));
        expect(fn () => $backups->verifyIsolatedRestore(
            $tenantA['tenant_id'],
            $tenantA['principal_id'],
            $created['backup_id'],
            fn (): bool => true,
        ))->toThrow(BackupException::class, 'Backup manifest metadata does not match the control-plane record.');
        $fs->write($manifestKey, $originalManifest);

        // Tampered ciphertext fails checksum verification before restore runs
        $fs->write($created['object_key'], 'corrupted-bytes');
        expect(fn () => $backups->verifyIsolatedRestore(
            $tenantA['tenant_id'],
            $tenantA['principal_id'],
            $created['backup_id'],
            fn (): bool => true,
        ))->toThrow(BackupException::class, 'checksum mismatch');
    });
});
