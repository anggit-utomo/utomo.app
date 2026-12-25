<?php

declare(strict_types=1);

namespace App\StudioInsights\Service;

use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\StudioInsights\Contract\InsightsReaderInterface;
use App\StudioInsights\ValueObject\TruthfulMetric;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use PDO;
use PDOException;
use Throwable;

class PgsqlInsightsReader implements InsightsReaderInterface
{
    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly StudioLimitsResolverInterface $limitsResolver,
        private readonly ?QueryBuilderFactoryInterface $queryBuilder = null,
    ) {}

    public function readInsights(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
    ): array {
        $limits = $this->limitsResolver->resolveForTenant($tenantId);

        /** @var array{database_size_bytes: TruthfulMetric, active_connections: TruthfulMetric, sessions: list<array{application_name: string, state: string, backend_start: ?string}>} $metrics */
        $metrics = $this->connectionManager->withTenantConnection(
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
            static function (PDO $pdo): array {
                // 1. Database size (bytes).
                try {
                    $sizeVal = $pdo->query('SELECT pg_database_size(current_database())')->fetchColumn();
                    $sizeMetric = $sizeVal === false
                        ? TruthfulMetric::unknown('size_unavailable')
                        : TruthfulMetric::value((int) $sizeVal, 'bytes');
                } catch (PDOException $exception) {
                    $sizeMetric = (string) $exception->getCode() === '42501'
                        ? TruthfulMetric::denied('insufficient_privilege')
                        : TruthfulMetric::unknown('query_failed');
                } catch (Throwable) {
                    $sizeMetric = TruthfulMetric::unknown('query_failed');
                }

                // 2. Scoped pg_stat_activity (never expose other tenants or raw query text).
                // Separate COUNT(*) query so active_connections is never artificially capped at 50.
                $sessions = [];
                try {
                    $countVal = $pdo->query(
                        'SELECT COUNT(*) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid()',
                    )->fetchColumn();
                    $activeConnMetric = $countVal === false
                        ? TruthfulMetric::unknown('count_unavailable')
                        : TruthfulMetric::value((int) $countVal, 'connections');

                    $stmt = $pdo->query(
                        "SELECT "
                        . "  COALESCE(application_name, '') AS application_name, "
                        . "  COALESCE(state, 'unknown') AS state, "
                        . "  backend_start::text AS backend_start "
                        . "FROM pg_stat_activity "
                        . "WHERE datname = current_database() "
                        . "AND pid <> pg_backend_pid() "
                        . "ORDER BY backend_start DESC NULLS LAST "
                        . "LIMIT 50",
                    );
                    if ($stmt !== false) {
                        /** @var list<array{application_name: string, state: string, backend_start: ?string}> $rows */
                        $rows = array_map(
                            static fn (array $row): array => [
                                'application_name' => (string) $row['application_name'],
                                'state' => (string) $row['state'],
                                'backend_start' => $row['backend_start'] === null ? null : (string) $row['backend_start'],
                            ],
                            $stmt->fetchAll(PDO::FETCH_ASSOC),
                        );
                        $sessions = $rows;
                    }
                } catch (PDOException $exception) {
                    $activeConnMetric = (string) $exception->getCode() === '42501'
                        ? TruthfulMetric::denied('insufficient_privilege')
                        : TruthfulMetric::unknown('query_failed');
                } catch (Throwable) {
                    $activeConnMetric = TruthfulMetric::unknown('query_failed');
                }

                return [
                    'database_size_bytes' => $sizeMetric,
                    'active_connections' => $activeConnMetric,
                    'sessions' => array_values($sessions),
                ];
            },
        );

        // Backup verification status from control-plane records (never fake 0).
        $backupMetric = $this->readBackupStatus($tenantId, $databaseResourceId, $generation);

        // DL-381 / DL-535: Free tier excludes read replicas — never return fake 0.
        $replicationMetric = $limits->replicationInsights
            ? TruthfulMetric::absent('no_replica_configured')
            : TruthfulMetric::absent('unavailable_for_plan');

        return [
            'plan' => $limits->plan,
            'database_size_bytes' => $metrics['database_size_bytes']->toArray(),
            'active_connections' => $metrics['active_connections']->toArray(),
            'backup_status' => $backupMetric->toArray(),
            'replication_lag' => $replicationMetric->toArray(),
            'sessions' => $metrics['sessions'],
        ];
    }

    private function readBackupStatus(string $tenantId, string $resourceId, int $generation): TruthfulMetric
    {
        if ($this->queryBuilder === null) {
            return TruthfulMetric::unknown('backup_repository_unavailable');
        }

        try {
            $latest = $this->queryBuilder->create()
                ->table('backup_artifacts')
                ->select('status')
                ->where('tenant_id', '=', $tenantId)
                ->where('database_resource_id', '=', $resourceId)
                ->where('generation', '=', $generation)
                ->orderBy('created_at', 'DESC')
                ->first();

            if ($latest === null) {
                return TruthfulMetric::absent('no_backup_recorded');
            }

            return TruthfulMetric::value((string) $latest['status']);
        } catch (Throwable) {
            return TruthfulMetric::unknown('backup_query_failed');
        }
    }
}
