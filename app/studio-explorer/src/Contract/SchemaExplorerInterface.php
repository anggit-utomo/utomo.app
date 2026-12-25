<?php

declare(strict_types=1);

namespace App\StudioExplorer\Contract;

interface SchemaExplorerInterface
{
    /**
     * @return list<string>
     */
    public function listSchemas(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array;

    /**
     * @return list<array{name: string, type: string}>
     */
    public function listObjects(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema = 'public',
    ): array;

    /**
     * @return array{
     *     schema: string,
     *     table: string,
     *     columns: list<array{name: string, data_type: string, nullable: bool, default: ?string, is_primary_key: bool}>,
     *     indexes: list<array{name: string, is_unique: bool, is_primary: bool, columns: list<string>}>,
     *     constraints: list<array{name: string, type: string, definition: string}>
     * }
     */
    public function describeTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
    ): array;
}
