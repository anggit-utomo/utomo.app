<?php

declare(strict_types=1);

namespace App\Identity\Contract;

interface EmailVerificationServiceInterface
{
    /**
     * Generates a single-use token (stores SHA-256 digest only) and sends the verification email.
     *
     * @return string Verification URL sent to the user
     */
    public function sendVerificationEmail(
        string $principalId,
        string $email,
        string $baseUrl,
        int $ttlSeconds = 86400,
    ): string;

    /**
     * Consumes a single-use verification token and marks the principal's email as verified.
     *
     * @return string Verified principal ID
     */
    public function verifyToken(string $plainToken): string;
}
