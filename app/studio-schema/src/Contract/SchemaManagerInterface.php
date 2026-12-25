<?php

declare(strict_types=1);

namespace App\StudioSchema\Contract;

interface SchemaManagerInterface
{
    /**
     * @return array{
     *     schema: string,
     *     table: string,
     *     has_dependencies: bool,
     *     referencing_foreign_keys: list<array{schema: string, table: string, constraint_name: string}>,
     *     referencing_views: list<array{schema: string, view: string}>,
     *     mode_default: string,
     *     safe_to_drop_restrict: bool
     * }
     */
    public function previewDropTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
    ): array;

    /**
     * @return array{schema: string, table: string, mode: string, dropped: bool}
     */
    public function dropTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        bool $cascade = false,
        bool $confirmedCascade = false,
    ): array;
}
