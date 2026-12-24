<?php

declare(strict_types=1);

use App\Backup\Exception\BackupException;
use App\Backup\Service\AesGcmBackupEnvelope;

it('rejects missing or invalid length encryption keys loudly', function (string $badKey): void {
    expect(fn () => new AesGcmBackupEnvelope($badKey))
        ->toThrow(BackupException::class, 'BACKUP_ENCRYPTION_KEY');
})->with([
    '',
    'too-short',
    base64_encode('only-16-bytes-ok'),
]);

it('round-trips AES-256-GCM encryption with key_version, AAD binding, and SHA-256 checksum', function (): void {
    $key = base64_encode(random_bytes(32));
    $envelope = new AesGcmBackupEnvelope($key, 'v1');
    $aad = 'tenant-1:db-1:1';
    $payload = 'PGDMP-logical-backup-payload';

    $sealed = $envelope->encrypt($payload, $aad);

    expect($sealed['key_version'])->toBe('v1');
    expect($sealed['ciphertext'])->not->toBe($payload);
    expect($sealed['ciphertext_sha256'])->toBe(hash('sha256', $sealed['ciphertext']));
    expect($sealed['byte_size'])->toBe(strlen($sealed['ciphertext']));

    $opened = $envelope->decrypt(
        $sealed['ciphertext'],
        $sealed['iv'],
        $sealed['tag'],
        $sealed['ciphertext_sha256'],
        $aad,
    );
    expect($opened)->toBe($payload);

    // Tampered ciphertext fails checksum check
    $tampered = $sealed['ciphertext'] . 'x';
    expect(fn () => $envelope->decrypt($tampered, $sealed['iv'], $sealed['tag'], $sealed['ciphertext_sha256'], $aad))
        ->toThrow(BackupException::class, 'checksum mismatch');

    // Wrong AAD fails authentication tag check
    expect(fn () => $envelope->decrypt($sealed['ciphertext'], $sealed['iv'], $sealed['tag'], $sealed['ciphertext_sha256'], 'tenant-2:db-1:1'))
        ->toThrow(BackupException::class, 'authentication tag or key mismatch');
});
