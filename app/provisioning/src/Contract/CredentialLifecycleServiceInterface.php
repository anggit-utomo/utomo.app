<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

interface CredentialLifecycleServiceInterface
{
    /**
     * Rotates the database role password, terminates active sessions, checks for zero remaining
     * sessions before marking revocation_verified_at, and returns the new password ONCE.
     *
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
    ): array;

    /**
     * Invalidates the database role password, terminates active sessions, and sets
     * revocation_verified_at ONLY when countActiveSessions() === 0.
     *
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
    ): array;
}
