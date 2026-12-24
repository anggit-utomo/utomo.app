<?php

declare(strict_types=1);

namespace App\Backup\Contract;

interface BackupEnvelopeInterface
{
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
    public function encrypt(string $plaintext, string $aad = ''): array;

    public function decrypt(
        string $ciphertext,
        string $ivBase64,
        string $tagBase64,
        string $expectedSha256,
        string $aad = '',
    ): string;
}
