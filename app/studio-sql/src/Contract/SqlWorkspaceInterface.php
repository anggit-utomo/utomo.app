<?php

declare(strict_types=1);

namespace App\StudioSql\Contract;

use App\StudioSql\Enum\SqlExecutionMode;

interface SqlWorkspaceInterface
{
    /**
     * @return array{
     *     mode: string,
     *     columns: list<string>,
     *     rows: list<array<string, mixed>>,
     *     row_count: int,
     *     truncated: bool,
     *     duration_ms: int,
     *     statement_sha256: string,
     *     statement_timeout_ms: int
     * }
     */
    public function execute(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $sql,
        SqlExecutionMode $mode = SqlExecutionMode::ReadOnly,
    ): array;
}
