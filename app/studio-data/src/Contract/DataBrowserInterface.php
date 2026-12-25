<?php

declare(strict_types=1);

namespace App\StudioData\Contract;

interface DataBrowserInterface
{
    /**
     * @return array{
     *     schema: string,
     *     table: string,
     *     read_only: bool,
     *     key_columns: list<string>,
     *     columns: list<string>,
     *     rows: list<array<string, mixed>>,
     *     limit: int,
     *     offset: int,
     *     truncated: bool
     * }
     */
    public function browseRows(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        int $limit = 50,
        int $offset = 0,
        ?string $orderBy = null,
        string $direction = 'asc',
    ): array;

    /**
     * @param array<string, mixed> $keyValues
     * @param array<string, mixed> $changes
     * @return array{affected_rows: int}
     */
    public function updateRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $keyValues,
        array $changes,
    ): array;

    /**
     * @param array<string, mixed> $keyValues
     * @return array{affected_rows: int}
     */
    public function deleteRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $keyValues,
    ): array;

    /**
     * @param array<string, mixed> $values
     * @return array{affected_rows: int}
     */
    public function insertRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $values,
    ): array;
}
