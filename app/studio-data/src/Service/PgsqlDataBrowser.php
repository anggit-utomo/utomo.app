<?php

declare(strict_types=1);

namespace App\StudioData\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\StudioData\Contract\DataBrowserInterface;
use App\StudioData\Exception\StudioDataException;
use PDO;

class PgsqlDataBrowser implements DataBrowserInterface
{
    private const string IDENTIFIER_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/';

    /** @var list<string> */
    private const array BLOCKED_SCHEMAS = ['pg_catalog', 'information_schema', 'pg_toast'];

    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly StudioLimitsResolverInterface $limitsResolver,
        private readonly AuditLoggerInterface $auditLogger,
    ) {}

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
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        $limits = $this->limitsResolver->resolveForTenant($tenantId);
        $effectiveLimit = max(1, min($limit, $limits->maxRows));
        $effectiveOffset = max(0, $offset);
        $orderDir = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

        if ($orderBy !== null && $orderBy !== '') {
            $this->assertValidIdentifier($orderBy);
        }

        /** @var array{schema: string, table: string, read_only: bool, key_columns: list<string>, columns: list<string>, rows: list<array<string, mixed>>, limit: int, offset: int, truncated: bool} $result */
        $result = $this->connectionManager->withTenantConnection(
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            function (PDO $pdo) use ($schema, $table, $effectiveLimit, $effectiveOffset, $orderBy, $orderDir): array {
                $keyColumns = $this->findStableUniqueKey($pdo, $schema, $table);
                $columns = $this->findTableColumns($pdo, $schema, $table);

                $orderClause = ($orderBy !== null && $orderBy !== '')
                    ? sprintf(' ORDER BY "%s" %s', $orderBy, $orderDir)
                    : '';

                $stmt = $pdo->prepare(sprintf(
                    'SELECT * FROM "%s"."%s"%s LIMIT :limit OFFSET :offset',
                    $schema,
                    $table,
                    $orderClause,
                ));
                $stmt->bindValue(':limit', $effectiveLimit + 1, PDO::PARAM_INT);
                $stmt->bindValue(':offset', $effectiveOffset, PDO::PARAM_INT);
                $stmt->execute();

                /** @var list<array<string, mixed>> $rows */
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $truncated = count($rows) > $effectiveLimit;
                if ($truncated) {
                    array_pop($rows);
                }

                return [
                    'schema' => $schema,
                    'table' => $table,
                    'read_only' => $keyColumns === [],
                    'key_columns' => $keyColumns,
                    'columns' => $columns,
                    'rows' => array_values($rows),
                    'limit' => $effectiveLimit,
                    'offset' => $effectiveOffset,
                    'truncated' => $truncated,
                ];
            },
        );

        return $result;
    }

    public function insertRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $values,
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        if ($values === []) {
            throw StudioDataException::emptyPayload();
        }

        $cols = array_keys($values);
        foreach ($cols as $col) {
            $this->assertValidIdentifier((string) $col);
        }

        /** @var int $affected */
        $affected = $this->connectionManager->withTenantConnection(
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            static function (PDO $pdo) use ($schema, $table, $values, $cols): int {
                $quotedCols = implode(', ', array_map(static fn (string $c): string => '"' . $c . '"', $cols));
                $placeholders = implode(', ', array_map(static fn (int $i): string => ':v' . $i, array_keys($cols)));
                $stmt = $pdo->prepare(sprintf('INSERT INTO "%s"."%s" (%s) VALUES (%s)', $schema, $table, $quotedCols, $placeholders));
                $idx = 0;
                foreach ($values as $value) {
                    $stmt->bindValue(':v' . $idx, $value);
                    $idx++;
                }
                $stmt->execute();

                return $stmt->rowCount();
            },
        );

        $this->auditMutation($tenantId, $principalId, $databaseResourceId, $generation, 'studio.data.insert', $affected);

        return ['affected_rows' => $affected];
    }

    public function updateRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $keyValues,
        array $changes,
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        if ($changes === []) {
            throw StudioDataException::emptyPayload();
        }

        foreach (array_keys($changes) as $col) {
            $this->assertValidIdentifier((string) $col);
        }

        /** @var int $affected */
        try {
            $affected = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                function (PDO $pdo) use ($schema, $table, $keyValues, $changes): int {
                    $keyCols = $this->assertAndResolveKey($pdo, $schema, $table, $keyValues);

                    $setClauses = [];
                    $bindings = [];
                    $i = 0;
                    foreach ($changes as $col => $value) {
                        $param = ':s' . $i++;
                        $setClauses[] = sprintf('"%s" = %s', $col, $param);
                        $bindings[$param] = $value;
                    }

                    [$whereSql, $keyBindings] = $this->buildKeyWhereClause($keyCols, $keyValues);
                    $bindings = [...$bindings, ...$keyBindings];

                    $stmt = $pdo->prepare(sprintf(
                        'UPDATE "%s"."%s" SET %s WHERE %s',
                        $schema,
                        $table,
                        implode(', ', $setClauses),
                        $whereSql,
                    ));
                    $stmt->execute($bindings);

                    return $stmt->rowCount();
                },
            );
        } catch (\Throwable $exception) {
            $this->auditMutation($tenantId, $principalId, $databaseResourceId, $generation, 'studio.data.update', 0, 'failed');
            throw $exception;
        }

        $this->auditMutation($tenantId, $principalId, $databaseResourceId, $generation, 'studio.data.update', $affected);

        return ['affected_rows' => $affected];
    }

    public function deleteRow(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $schema,
        string $table,
        array $keyValues,
    ): array {
        $this->assertAllowedSchema($schema);
        $this->assertValidIdentifier($table);

        /** @var int $affected */
        try {
            $affected = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                function (PDO $pdo) use ($schema, $table, $keyValues): int {
                    $keyCols = $this->assertAndResolveKey($pdo, $schema, $table, $keyValues);
                    [$whereSql, $bindings] = $this->buildKeyWhereClause($keyCols, $keyValues);

                    $stmt = $pdo->prepare(sprintf(
                        'DELETE FROM "%s"."%s" WHERE %s',
                        $schema,
                        $table,
                        $whereSql,
                    ));
                    $stmt->execute($bindings);

                    return $stmt->rowCount();
                },
            );
        } catch (\Throwable $exception) {
            $this->auditMutation($tenantId, $principalId, $databaseResourceId, $generation, 'studio.data.delete', 0, 'failed');
            throw $exception;
        }

        $this->auditMutation($tenantId, $principalId, $databaseResourceId, $generation, 'studio.data.delete', $affected);

        return ['affected_rows' => $affected];
    }

    /**
     * @param list<string> $keyCols
     * @param array<string, mixed> $keyValues
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildKeyWhereClause(array $keyCols, array $keyValues): array
    {
        $whereClauses = [];
        $bindings = [];
        foreach ($keyCols as $index => $col) {
            $param = ':k' . $index;
            $whereClauses[] = sprintf('"%s" = %s', $col, $param);
            $bindings[$param] = $keyValues[$col];
        }

        return [implode(' AND ', $whereClauses), $bindings];
    }

    /**
     * @param array<string, mixed> $keyValues
     * @return list<string>
     */
    private function assertAndResolveKey(PDO $pdo, string $schema, string $table, array $keyValues): array
    {
        $keyCols = $this->findStableUniqueKey($pdo, $schema, $table);
        if ($keyCols === []) {
            throw StudioDataException::readOnlyNoStableKey($schema, $table);
        }

        foreach ($keyCols as $col) {
            if (!array_key_exists($col, $keyValues) || $keyValues[$col] === null) {
                throw StudioDataException::missingKeyColumns($schema, $table);
            }
        }

        return $keyCols;
    }

    /**
     * Returns primary key columns, or columns of the first non-nullable unique index (none if absent).
     *
     * @return list<string>
     */
    private function findStableUniqueKey(PDO $pdo, string $schema, string $table): array
    {
        $stmt = $pdo->prepare(
            "SELECT i.indisprimary, "
            . "  ARRAY("
            . "    SELECT a.attname FROM unnest(i.indkey) WITH ORDINALITY AS k(attnum, ord) "
            . "    JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = k.attnum "
            . "    ORDER BY k.ord"
            . "  ) AS columns, "
            . "  BOOL_AND(a2.attnotnull) AS all_not_null "
            . "FROM pg_index i "
            . "JOIN pg_class t ON t.oid = i.indrelid "
            . "JOIN pg_namespace n ON n.oid = t.relnamespace "
            . "JOIN unnest(i.indkey) AS k2(attnum) ON TRUE "
            . "JOIN pg_attribute a2 ON a2.attrelid = t.oid AND a2.attnum = k2.attnum "
            . "WHERE n.nspname = :schema AND t.relname = :table "
            . "AND i.indisunique = TRUE AND i.indisvalid = TRUE AND i.indpred IS NULL AND i.indexprs IS NULL "
            . "GROUP BY i.indexrelid, i.indisprimary, i.indkey, t.oid "
            . "HAVING BOOL_AND(a2.attnotnull) = TRUE AND COUNT(a2.attnum) = i.indnkeyatts "
            . "ORDER BY i.indisprimary DESC, i.indexrelid ASC "
            . "LIMIT 1",
        );
        $stmt->execute(['schema' => $schema, 'table' => $table]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return [];
        }

        $rawCols = trim((string) ($row['columns'] ?? '{}'), '{}');
        if ($rawCols === '') {
            return [];
        }

        return array_values(array_map(
            static fn (string $c): string => trim($c, '"'),
            explode(',', $rawCols),
        ));
    }

    /**
     * @return list<string>
     */
    private function findTableColumns(PDO $pdo, string $schema, string $table): array
    {
        $stmt = $pdo->prepare(
            "SELECT a.attname FROM pg_attribute a "
            . "JOIN pg_class c ON c.oid = a.attrelid "
            . "JOIN pg_namespace n ON n.oid = c.relnamespace "
            . "WHERE n.nspname = :schema AND c.relname = :table "
            . "AND a.attnum > 0 AND NOT a.attisdropped "
            . "ORDER BY a.attnum ASC",
        );
        $stmt->execute(['schema' => $schema, 'table' => $table]);

        return array_values(array_map(
            static fn (mixed $col): string => (string) $col,
            $stmt->fetchAll(PDO::FETCH_COLUMN),
        ));
    }

    private function auditMutation(
        string $tenantId,
        string $principalId,
        string $resourceId,
        int $generation,
        string $action,
        int $affectedRows,
        string $outcome = 'succeeded',
    ): void {
        $this->auditLogger->record(
            id: self::uuidV4(),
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
                'row_count' => $affectedRows,
            ],
        );
    }

    private function assertAllowedSchema(string $schema): void
    {
        $this->assertValidIdentifier($schema);
        $lower = strtolower($schema);
        if (in_array($lower, self::BLOCKED_SCHEMAS, true) || str_starts_with($lower, 'pg_temp_') || str_starts_with($lower, 'pg_toast_temp_')) {
            throw StudioDataException::invalidIdentifier($schema);
        }
    }

    private function assertValidIdentifier(string $identifier): void
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw StudioDataException::invalidIdentifier($identifier);
        }
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
