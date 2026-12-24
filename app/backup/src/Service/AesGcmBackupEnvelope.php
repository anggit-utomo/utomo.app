<?php

declare(strict_types=1);

namespace App\Backup\Service;

use App\Backup\Contract\BackupEnvelopeInterface;
use App\Backup\Exception\BackupException;

class AesGcmBackupEnvelope implements BackupEnvelopeInterface
{
    private const string CIPHER = 'aes-256-gcm';

    private const int KEY_BYTES = 32;

    private const int IV_BYTES = 12;

    private const int TAG_BYTES = 16;

    private readonly string $rawKey;

    public function __construct(
        string $encodedKey,
        private readonly string $keyVersion = 'v1',
    ) {
        $this->rawKey = $this->decodeKey($encodedKey);
    }

    /**
     * @return array{
     *     key_version: string,
     *     ciphertext: string,
     *     iv: string,
     *     tag: string,
     *     ciphertext_sha256: string,
     *     byte_size: int
     * }
     */
    public function encrypt(string $plaintext, string $aad = ''): array
    {
        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->rawKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            self::TAG_BYTES,
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_BYTES) {
            throw BackupException::encryptionFailed();
        }

        return [
            'key_version' => $this->keyVersion,
            'ciphertext' => $ciphertext,
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'ciphertext_sha256' => hash('sha256', $ciphertext),
            'byte_size' => strlen($ciphertext),
        ];
    }

    public function decrypt(
        string $ciphertext,
        string $ivBase64,
        string $tagBase64,
        string $expectedSha256,
        string $aad = '',
    ): string {
        $actualSha256 = hash('sha256', $ciphertext);
        if (!hash_equals(strtolower($expectedSha256), strtolower($actualSha256))) {
            throw BackupException::checksumMismatch($expectedSha256, $actualSha256);
        }

        $iv = base64_decode($ivBase64, true);
        $tag = base64_decode($tagBase64, true);
        if ($iv === false || strlen($iv) !== self::IV_BYTES || $tag === false || strlen($tag) !== self::TAG_BYTES) {
            throw BackupException::decryptionFailed();
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->rawKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
        );

        if ($plaintext === false) {
            throw BackupException::decryptionFailed();
        }

        return $plaintext;
    }

    private function decodeKey(string $encodedKey): string
    {
        $trimmed = trim($encodedKey);
        if ($trimmed === '') {
            throw BackupException::missingOrInvalidKey();
        }

        if (preg_match('/^[0-9a-fA-F]{64}$/', $trimmed) === 1) {
            $decoded = hex2bin($trimmed);
            if ($decoded !== false && strlen($decoded) === self::KEY_BYTES) {
                return $decoded;
            }
        }

        $decoded = base64_decode($trimmed, true);
        if ($decoded !== false && strlen($decoded) === self::KEY_BYTES) {
            return $decoded;
        }

        throw BackupException::missingOrInvalidKey();
    }
}
