<?php

declare(strict_types=1);

namespace App\StudioSql\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Support\Uuid;
use App\StudioSql\Contract\SqlWorkspaceInterface;
use App\StudioSql\Enum\SqlExecutionMode;
use App\StudioSql\Exception\StudioSqlException;
use App\StudioSql\Support\SingleStatementSqlGuard;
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

        $statement = SingleStatementSqlGuard::assertSingleStatement($trimmed);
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
            id: Uuid::v4(),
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
}
