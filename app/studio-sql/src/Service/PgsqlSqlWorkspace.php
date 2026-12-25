<?php

declare(strict_types=1);

namespace App\StudioSql\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\StudioSql\Contract\SqlWorkspaceInterface;
use App\StudioSql\Enum\SqlExecutionMode;
use App\StudioSql\Exception\StudioSqlException;
use PDO;
use PDOException;
use Throwable;

class PgsqlSqlWorkspace implements SqlWorkspaceInterface
{
    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly StudioLimitsResolverInterface $limitsResolver,
        private readonly AuditLoggerInterface $auditLogger,
    ) {}

    public function execute(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        string $sql,
        SqlExecutionMode $mode = SqlExecutionMode::ReadOnly,
    ): array {
        $trimmed = trim($sql);
        if ($trimmed === '') {
            throw StudioSqlException::emptyStatement();
        }

        $statement = $this->assertSingleStatement($trimmed);
        $statementSha256 = hash('sha256', $statement);
        $limits = $this->limitsResolver->resolveForTenant($tenantId);
        $startedAt = hrtime(true);

        try {
            /** @var array{columns: list<string>, rows: list<array<string, mixed>>, row_count: int, truncated: bool} $result */
            $result = $this->connectionManager->withTenantConnection(
                $tenantId,
                $principalId,
                $databaseResourceId,
                $generation,
                static function (PDO $pdo) use ($statement, $mode, $limits): array {
                    $pdo->beginTransaction();

                    try {
                        if ($mode === SqlExecutionMode::ReadOnly) {
                            $pdo->exec('SET TRANSACTION READ ONLY');
                        }

                        $pdo->exec(sprintf("SET LOCAL statement_timeout = '%dms'", max(100, $limits->statementTimeoutMs)));

                        $stmt = $pdo->query($statement);
                        if ($stmt === false) {
                            $pdo->commit();

                            return ['columns' => [], 'rows' => [], 'row_count' => 0, 'truncated' => false];
                        }

                        $columnCount = $stmt->columnCount();
                        if ($columnCount === 0) {
                            $affected = $stmt->rowCount();
                            $pdo->commit();

                            return ['columns' => [], 'rows' => [], 'row_count' => $affected, 'truncated' => false];
                        }

                        $columns = [];
                        for ($i = 0; $i < $columnCount; $i++) {
                            $meta = $stmt->getColumnMeta($i);
                            $columns[] = (string) ($meta['name'] ?? ('col_' . $i));
                        }

                        $rows = [];
                        $truncated = false;
                        while (true) {
                            $row = $stmt->fetch(PDO::FETCH_ASSOC);
                            if ($row === false) {
                                break;
                            }
                            if (count($rows) >= $limits->maxRows) {
                                $truncated = true;
                                break;
                            }
                            $rows[] = $row;
                        }
                        $stmt->closeCursor();

                        $pdo->commit();

                        return [
                            'columns' => $columns,
                            'rows' => $rows,
                            'row_count' => count($rows),
                            'truncated' => $truncated,
                        ];
                    } catch (Throwable $exception) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        throw $exception;
                    }
                },
            );
        } catch (PDOException $exception) {
            $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $sqlState = (string) ($exception->getCode() ?: 'UNKNOWN');
            $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, $mode, $statementSha256, $durationMs, 0, 'failed');

            throw StudioSqlException::executionFailed($sqlState, $mode->value, $statementSha256);
        }

        $durationMs = (int) ((hrtime(true) - $startedAt) / 1_000_000);
        $this->recordAudit($tenantId, $principalId, $databaseResourceId, $generation, $mode, $statementSha256, $durationMs, $result['row_count'], 'succeeded');

        return [
            'mode' => $mode->value,
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'row_count' => $result['row_count'],
            'truncated' => $result['truncated'],
            'duration_ms' => $durationMs,
            'statement_sha256' => $statementSha256,
            'statement_timeout_ms' => $limits->statementTimeoutMs,
        ];
    }

    /**
     * Rejects inputs containing more than one top-level SQL statement, ignoring semicolons
     * inside quoted literals, identifiers, comments, or dollar-quoted blocks.
     */
    private function assertSingleStatement(string $sql): string
    {
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inLineComment = false;
        $inBlockComment = false;
        $dollarTag = null;
        $seenSemicolon = false;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if ($dollarTag !== null) {
                if ($ch === '$' && substr($sql, $i, strlen($dollarTag)) === $dollarTag) {
                    $i += strlen($dollarTag) - 1;
                    $dollarTag = null;
                }
                continue;
            }

            if ($inSingle) {
                if ($ch === "'" && $next === "'") {
                    $i++;
                } elseif ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($inDouble) {
                if ($ch === '"' && $next === '"') {
                    $i++;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }

            if ($seenSemicolon && !ctype_space($ch)) {
                // Allow trailing line/block comments after a single semicolon.
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }

                throw StudioSqlException::multiStatementDenied();
            }

            if ($ch === '-' && $next === '-') {
                $inLineComment = true;
                $i++;
                continue;
            }

            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
                continue;
            }

            if ($ch === '$' && preg_match('/^\$[a-zA-Z_0-9]*\$/', substr($sql, $i), $m) === 1) {
                $dollarTag = $m[0];
                $i += strlen($dollarTag) - 1;
                continue;
            }

            if ($ch === ';') {
                $seenSemicolon = true;
            }
        }

        return $sql;
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $resourceId,
        int $generation,
        SqlExecutionMode $mode,
        string $statementSha256,
        int $durationMs,
        int $rowCount,
        string $outcome,
    ): void {
        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: 'studio.sql.execute',
            targetType: 'database_resource',
            targetId: $resourceId,
            targetGeneration: $generation,
            outcome: $outcome,
            metadata: [
                'resource_id' => $resourceId,
                'generation' => $generation,
                'mode' => $mode->value,
                'statement_sha256' => $statementSha256,
                'duration_ms' => $durationMs,
                'row_count' => $rowCount,
            ],
        );
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
