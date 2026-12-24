<?php

declare(strict_types=1);

namespace App\Identity\Contract;

use DateTimeImmutable;

interface AuthServiceInterface
{
    public function register(string $principalId, string $email, string $plainPassword): string;

    public function verifyCredentials(string $email, string $plainPassword): string;

    public function markEmailVerified(string $principalId, DateTimeImmutable $verifiedAt): void;

    public function issueSession(string $principalId, int $ttlSeconds = 86400): string;

    public function resolveActiveSession(string $sessionId): ?string;

    public function revokeSession(string $sessionId): void;
}
