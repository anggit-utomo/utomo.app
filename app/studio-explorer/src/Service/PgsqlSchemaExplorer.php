<?php

declare(strict_types=1);

namespace App\StudioExplorer\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Support\PgsqlIdentifierGuard;
use App\Provisioning\Support\Uuid;
use App\StudioExplorer\Contract\SchemaExplorerInterface;
use App\StudioExplorer\Exception\StudioExplorerException;
use InvalidArgumentException;
use PDO;
use Throwable;

class PgsqlSchemaExplorer implements SchemaExplorerInterface
{
    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly AuditLoggerInterface $auditLogger,
    ) {}

    public function listSchemas(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        /** @var list<string> $schemas */
        try {
            $schemas = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                static function (PDO $pdo): array {
                    $stmt = $pdo->query(
                        "SELECT nspname FROM pg_namespace "
                        . "WHERE nspname NOT IN ('pg_catalog', 'information_schema', 'pg_toast') "
                        . "AND nspname NOT LIKE 'pg_temp_%' "
                        . "AND nspname NOT LIKE 'pg_toast_temp_%' "
                        . "ORDER BY nspname ASC",
                    );

                    return array_values(array_map(
                        static fn (mixed $name): string => (string) $name,
                        $stmt->fetchAll(PDO::FETCH_COLUMN),
                    ));
                },
            );
        } catch (Throwable $exception) {
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, 'studio.explorer.list_schemas', 'failed');
            throw $exception;
        }

        return $schemas;
    }

    public function listObjects(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema = 'public',
    ): array {
        try {
            $this->assertAllowedSchema($schema);
        } catch (StudioExplorerException $exception) {
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, 'studio.explorer.list_objects', 'denied');
            throw $exception;
        }

        /** @var list<array{name: string, type: string}> $objects */
        try {
            $objects = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                static function (PDO $pdo) use ($schema): array {
                    $stmt = $pdo->prepare(
                        "SELECT c.relname AS name, "
                        . "CASE c.relkind "
                        . "  WHEN 'r' THEN 'table' "
                        . "  WHEN 'p' THEN 'partitioned_table' "
                        . "  WHEN 'v' THEN 'view' "
                        . "  WHEN 'm' THEN 'materialized_view' "
                        . "  ELSE 'other' "
                        . "END AS type "
                        . "FROM pg_class c "
                        . "JOIN pg_namespace n ON n.oid = c.relnamespace "
                        . "WHERE n.nspname = :schema "
                        . "AND c.relkind IN ('r', 'p', 'v', 'm') "
                        . "ORDER BY c.relname ASC",
                    );
                    $stmt->execute(['schema' => $schema]);

                    /** @var list<array{name: string, type: string}> $rows */
                    $rows = array_map(
                        static fn (array $row): array => [
                            'name' => (string) $row['name'],
                            'type' => (string) $row['type'],
                        ],
                        $stmt->fetchAll(PDO::FETCH_ASSOC),
                    );

                    return $rows;
                },
            );
        } catch (Throwable $exception) {
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, 'studio.explorer.list_objects', 'failed');
            throw $exception;
        }

        return $objects;
    }

    public function describeTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
    ): array {
        try {
            $this->assertAllowedSchema($schema);
            $this->assertValidIdentifier($table);
        } catch (StudioExplorerException $exception) {
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, 'studio.explorer.describe_table', 'denied');
            throw $exception;
        }

        /** @var array{schema: string, table: string, columns: list<array{name: string, data_type: string, nullable: bool, default: ?string, is_primary_key: bool}>, indexes: list<array{name: string, is_unique: bool, is_primary: bool, columns: list<string>}>, constraints: list<array{name: string, type: string, definition: string}>} $result */
        try {
            $result = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                static function (PDO $pdo) use ($schema, $table): array {
                    $colStmt = $pdo->prepare(
                        "SELECT "
                        . "  a.attname AS name, "
                        . "  pg_catalog.format_type(a.atttypid, a.atttypmod) AS data_type, "
                        . "  NOT a.attnotnull AS nullable, "
                        . "  pg_get_expr(ad.adbin, ad.adrelid) AS column_default, "
                        . "  EXISTS ("
                        . "    SELECT 1 FROM pg_constraint con "
                        . "    WHERE con.conrelid = c.oid AND con.contype = 'p' AND a.attnum = ANY(con.conkey)"
                        . "  ) AS is_primary_key "
                        . "FROM pg_attribute a "
                        . "JOIN pg_class c ON c.oid = a.attrelid "
                        . "JOIN pg_namespace n ON n.oid = c.relnamespace "
                        . "LEFT JOIN pg_attrdef ad ON ad.adrelid = a.attrelid AND ad.adnum = a.attnum "
                        . "WHERE n.nspname = :schema AND c.relname = :table "
                        . "AND a.attnum > 0 AND NOT a.attisdropped "
                        . "ORDER BY a.attnum ASC",
                    );
                    $colStmt->execute(['schema' => $schema, 'table' => $table]);
                    $columns = array_map(
                        static fn (array $row): array => [
                            'name' => (string) $row['name'],
                            'data_type' => (string) $row['data_type'],
                            'nullable' => (bool) $row['nullable'],
                            'default' => $row['column_default'] === null ? null : (string) $row['column_default'],
                            'is_primary_key' => (bool) $row['is_primary_key'],
                        ],
                        $colStmt->fetchAll(PDO::FETCH_ASSOC),
                    );

                    $idxStmt = $pdo->prepare(
                        "SELECT "
                        . "  ic.relname AS name, "
                        . "  i.indisunique AS is_unique, "
                        . "  i.indisprimary AS is_primary, "
                        . "  ARRAY("
                        . "    SELECT a.attname FROM unnest(i.indkey) WITH ORDINALITY AS k(attnum, ord) "
                        . "    JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum "
                        . "    ORDER BY k.ord"
                        . "  ) AS columns "
                        . "FROM pg_index i "
                        . "JOIN pg_class t ON t.oid = i.indrelid "
                        . "JOIN pg_class ic ON ic.oid = i.indexrelid "
                        . "JOIN pg_namespace n ON n.oid = t.relnamespace "
                        . "WHERE n.nspname = :schema AND t.relname = :table "
                        . "ORDER BY ic.relname ASC",
                    );
                    $idxStmt->execute(['schema' => $schema, 'table' => $table]);
                    $indexes = array_map(
                        static function (array $row): array {
                            return [
                                'name' => (string) $row['name'],
                                'is_unique' => (bool) $row['is_unique'],
                                'is_primary' => (bool) $row['is_primary'],
                                'columns' => PgsqlIdentifierGuard::parseTextArray($row['columns'] ?? null),
                            ];
                        },
                        $idxStmt->fetchAll(PDO::FETCH_ASSOC),
                    );

                    $conStmt = $pdo->prepare(
                        "SELECT con.conname AS name, "
                        . "CASE con.contype "
                        . "  WHEN 'p' THEN 'primary_key' "
                        . "  WHEN 'u' THEN 'unique' "
                        . "  WHEN 'f' THEN 'foreign_key' "
                        . "  WHEN 'c' THEN 'check' "
                        . "  ELSE con.contype::text "
                        . "END AS type, "
                        . "pg_get_constraintdef(con.oid) AS definition "
                        . "FROM pg_constraint con "
                        . "JOIN pg_class c ON c.oid = con.conrelid "
                        . "JOIN pg_namespace n ON n.oid = c.relnamespace "
                        . "WHERE n.nspname = :schema AND c.relname = :table "
                        . "ORDER BY con.conname ASC",
                    );
                    $conStmt->execute(['schema' => $schema, 'table' => $table]);
                    $constraints = array_map(
                        static fn (array $row): array => [
                            'name' => (string) $row['name'],
                            'type' => (string) $row['type'],
                            'definition' => (string) $row['definition'],
                        ],
                        $conStmt->fetchAll(PDO::FETCH_ASSOC),
                    );

                    return [
                        'schema' => $schema,
                        'table' => $table,
                        'columns' => array_values($columns),
                        'indexes' => array_values($indexes),
                        'constraints' => array_values($constraints),
                    ];
                },
            );
        } catch (Throwable $exception) {
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, 'studio.explorer.describe_table', 'failed');
            throw $exception;
        }

        return $result;
    }

    private function assertAllowedSchema(string $schema): void
    {
        try {
            PgsqlIdentifierGuard::assertAllowedSchema($schema);
        } catch (InvalidArgumentException $exception) {
            throw str_contains($exception->getMessage(), 'System schema')
                ? StudioExplorerException::systemSchemaDenied($schema)
                : StudioExplorerException::invalidIdentifier($schema);
        }
    }

    private function assertValidIdentifier(string $identifier): void
    {
        try {
            PgsqlIdentifierGuard::assertValidIdentifier($identifier);
        } catch (InvalidArgumentException) {
            throw StudioExplorerException::invalidIdentifier($identifier);
        }
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $resourceId,
        int $generation,
        string $action,
        string $outcome,
    ): void {
        $this->auditLogger->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'database_resource',
            targetId: $resourceId,
            targetGeneration: $generation,
            outcome: $outcome,
            metadata: [
                'resource_id' => $resourceId,
                'generation' => $generation,
            ],
        );
    }
}
