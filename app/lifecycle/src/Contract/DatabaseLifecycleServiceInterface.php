<?php

declare(strict_types=1);

namespace App\Lifecycle\Contract;

interface DatabaseLifecycleServiceInterface
{
    /**
     * @return array{status: string, terminated_sessions: int, active_sessions_after: int}
     */
    public function suspend(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array;

    /**
     * @return array{status: string}
     */
    public function resume(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array;

    /**
     * @return array{intent_id: string, status: string, reclamation_verified: bool, terminated_sessions: int}
     */
    public function delete(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array;
}
