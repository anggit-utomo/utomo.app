<?php

declare(strict_types=1);

namespace App\StudioSchema\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Support\PgsqlIdentifierGuard;
use App\Provisioning\Support\Uuid;
use App\StudioSchema\Contract\SchemaManagerInterface;
use App\StudioSchema\Exception\StudioSchemaException;
use InvalidArgumentException;
use PDO;

class PgsqlSchemaManager implements SchemaManagerInterface
{
    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly AuditLoggerInterface $auditLogger,
    ) {}

    public function previewDropTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        /** @var array{schema: string, table: string, has_dependencies: bool, referencing_foreign_keys: list<array{schema: string, table: string, constraint_name: string}>, referencing_views: list<array{schema: string, view: string}>, mode_default: string, safe_to_drop_restrict: bool} $preview */
        $preview = $this->connectionManager->withTenantConnection(
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            fn (PDO $pdo): array => $this->inspectDependencies($pdo, $schema, $table),
        );

        return $preview;
    }

    public function dropTable(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        bool $cascade = false,
        bool $confirmedCascade = false,
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        if ($cascade && !$confirmedCascade) {
            throw StudioSchemaException::cascadeConfirmationRequired($schema, $table);
        }

        $mode = $cascade ? 'cascade' : 'restrict';

        try {
            $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                function (PDO $pdo) use ($schema, $table, $cascade): void {
                    if (!$cascade) {
                        $preview = $this->inspectDependencies($pdo, $schema, $table);
                        if ($preview['has_dependencies']) {
                            throw StudioSchemaException::dependenciesBlockDrop(
                                $schema,
                                $table,
                                count($preview['referencing_foreign_keys']),
                                count($preview['referencing_views']),
                            );
                        }
                    }

                    $sql = sprintf(
                        'DROP TABLE "%s"."%s" %s',
                        $schema,
                        $table,
                        $cascade ? 'CASCADE' : 'RESTRICT',
                    );
                    $pdo->exec($sql);
                },
            );
        } catch (\Throwable $exception) {
            $this->auditLogger->record(
                id: Uuid::v4(),
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'studio.schema.drop_table',
                targetType: 'database_resource',
                targetId: $databaseResourceId,
                targetGeneration: $generation,
                outcome: 'failed',
                metadata: [
                    'resource_id' => $databaseResourceId,
                    'generation' => $generation,
                    'mode' => $mode,
                ],
            );
            throw $exception;
        }

        $this->auditLogger->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: 'studio.schema.drop_table',
            targetType: 'database_resource',
            targetId: $databaseResourceId,
            targetGeneration: $generation,
            outcome: 'succeeded',
            metadata: [
                'resource_id' => $databaseResourceId,
                'generation' => $generation,
                'mode' => $mode,
            ],
        );

        return [
            'schema' => $schema,
            'table' => $table,
            'mode' => $mode,
            'dropped' => true,
        ];
    }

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
    private function inspectDependencies(PDO $pdo, string $schema, string $table): array
    {
        $fkStmt = $pdo->prepare(
            "SELECT sn.nspname AS schema, sc.relname AS table, con.conname AS constraint_name "
            . "FROM pg_constraint con "
            . "JOIN pg_class tc ON tc.oid = con.confrelid "
            . "JOIN pg_namespace tn ON tn.oid = tc.relnamespace "
            . "JOIN pg_class sc ON sc.oid = con.conrelid "
            . "JOIN pg_namespace sn ON sn.oid = sc.relnamespace "
            . "WHERE con.contype = 'f' AND tn.nspname = :schema AND tc.relname = :table "
            . "AND con.conrelid <> con.confrelid "
            . "ORDER BY sn.nspname, sc.relname, con.conname",
        );
        $fkStmt->execute(['schema' => $schema, 'table' => $table]);
        $fks = array_map(
            static fn (array $row): array => [
                'schema' => (string) $row['schema'],
                'table' => (string) $row['table'],
                'constraint_name' => (string) $row['constraint_name'],
            ],
            $fkStmt->fetchAll(PDO::FETCH_ASSOC),
        );

        $viewStmt = $pdo->prepare(
            "SELECT DISTINCT vn.nspname AS schema, vc.relname AS view "
            . "FROM pg_depend d "
            . "JOIN pg_rewrite r ON r.oid = d.objid "
            . "JOIN pg_class vc ON vc.oid = r.ev_class "
            . "JOIN pg_namespace vn ON vn.oid = vc.relnamespace "
            . "JOIN pg_class tc ON tc.oid = d.refobjid "
            . "JOIN pg_namespace tn ON tn.oid = tc.relnamespace "
            . "WHERE vc.relkind IN ('v', 'm') AND vc.oid <> tc.oid "
            . "AND tn.nspname = :schema AND tc.relname = :table "
            . "ORDER BY vn.nspname, vc.relname",
        );
        $viewStmt->execute(['schema' => $schema, 'table' => $table]);
        $views = array_map(
            static fn (array $row): array => [
                'schema' => (string) $row['schema'],
                'view' => (string) $row['view'],
            ],
            $viewStmt->fetchAll(PDO::FETCH_ASSOC),
        );

        $hasDependencies = $fks !== [] || $views !== [];

        return [
            'schema' => $schema,
            'table' => $table,
            'has_dependencies' => $hasDependencies,
            'referencing_foreign_keys' => array_values($fks),
            'referencing_views' => array_values($views),
            'mode_default' => 'restrict',
            'safe_to_drop_restrict' => !$hasDependencies,
        ];
    }

    private function assertAllowedSchema(string $schema): void
    {
        try {
            PgsqlIdentifierGuard::assertAllowedSchema($schema);
        } catch (InvalidArgumentException) {
            throw StudioSchemaException::invalidIdentifier($schema);
        }
    }

    private function assertValidIdentifier(string $identifier): void
    {
        try {
            PgsqlIdentifierGuard::assertValidIdentifier($identifier);
        } catch (InvalidArgumentException) {
            throw StudioSchemaException::invalidIdentifier($identifier);
        }
    }
}
