<?php

declare(strict_types=1);

namespace App\StudioInsights\Contract;

interface InsightsReaderInterface
{
    /**
     * @return array{
     *     plan: string,
     *     database_size_bytes: array{state: string, value: int|float|string|null, unit: ?string, reason: ?string},
     *     active_connections: array{state: string, value: int|float|string|null, unit: ?string, reason: ?string},
     *     backup_status: array{state: string, value: int|float|string|null, unit: ?string, reason: ?string},
     *     replication_lag: array{state: string, value: int|float|string|null, unit: ?string, reason: ?string},
     *     sessions: list<array{application_name: string, state: string, backend_start: ?string}>
     * }
     */
    public function readInsights(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array;
}
