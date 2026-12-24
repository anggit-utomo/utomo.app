<?php

declare(strict_types=1);

namespace App\Backup\Exception;

use Marko\Core\Exceptions\MarkoException;
use Throwable;

class BackupException extends MarkoException
{
    public static function missingOrInvalidKey(): self
    {
        return new self(
            message: 'BACKUP_ENCRYPTION_KEY must be a valid 32-byte key (base64-encoded or 64-char hex).',
            context: 'Backups require a dedicated encryption key separate from the application ENCRYPTION_KEY.',
            suggestion: 'Generate a 32-byte key (e.g. openssl rand -base64 32) and configure BACKUP_ENCRYPTION_KEY.',
        );
    }

    public static function encryptionFailed(): self
    {
        return new self(
            message: 'Failed to encrypt backup payload with AES-256-GCM.',
            context: 'OpenSSL could not seal the logical dump artifact.',
            suggestion: 'Verify the OpenSSL extension and BACKUP_ENCRYPTION_KEY configuration.',
        );
    }

    public static function decryptionFailed(): self
    {
        return new self(
            message: 'Failed to decrypt backup payload (authentication tag or key mismatch).',
            context: 'AES-256-GCM decryption failed, indicating tampered ciphertext, wrong AAD, or wrong key version.',
            suggestion: 'Verify key_version matches BACKUP_ENCRYPTION_KEY and inspect artifact integrity.',
        );
    }

    public static function checksumMismatch(string $expected, string $actual): self
    {
        return new self(
            message: 'Backup ciphertext checksum mismatch.',
            context: sprintf('Expected SHA-256 %s, got %s.', $expected, $actual),
            suggestion: 'Treat the backup artifact as corrupted and do not restore from it.',
        );
    }

    public static function destinationFailure(string $operation, string $reason, ?Throwable $previous = null): self
    {
        return new self(
            message: sprintf('Backup destination operation "%s" failed.', $operation),
            context: $reason,
            suggestion: 'Verify object storage endpoint, bucket, and credentials before retrying.',
            previous: $previous,
        );
    }

    public static function notFound(string $kind, string $id, string $tenantId): self
    {
        return new self(
            message: sprintf('%s was not found in the specified tenant.', $kind),
            context: sprintf('No %s %s belongs to tenant %s.', $kind, $id, $tenantId),
            suggestion: 'Verify the identifier, generation, and tenant scope.',
        );
    }

    public static function resourceDeleted(string $resourceId): self
    {
        return new self(
            message: 'Cannot create a backup for a deleted database resource.',
            context: sprintf('Database resource %s is already marked as deleted.', $resourceId),
            suggestion: 'Only active or suspended database resources can be backed up.',
        );
    }

    public static function manifestMismatch(string $field): self
    {
        return new self(
            message: 'Backup manifest metadata does not match the control-plane record.',
            context: sprintf('Manifest field "%s" failed integrity verification.', $field),
            suggestion: 'Treat the backup artifact as tampered or corrupted and do not restore from it.',
        );
    }
}
