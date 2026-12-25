<?php

declare(strict_types=1);

namespace App\StudioInsights\Service;

use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\StudioInsights\Contract\InsightsReaderInterface;
use App\StudioInsights\ValueObject\TruthfulMetric;
use PDO;
use PDOException;
use Throwable;

class PgsqlInsightsReader implements InsightsReaderInterface
{
    public function __construct(
        private readonly StudioConnectionManagerInterface $connectionManager,
        private readonly StudioLimitsResolverInterface $limitsResolver,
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
                $sessions = [];
                try {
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
                    $activeConnMetric = TruthfulMetric::value(count($sessions), 'connections');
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

        // DL-381 / DL-535: Free tier excludes read replicas — never return fake 0.
        $replicationMetric = $limits->replicationInsights
            ? TruthfulMetric::absent('no_replica_configured')
            : TruthfulMetric::absent('unavailable_for_plan');

        return [
            'plan' => $limits->plan,
            'database_size_bytes' => $metrics['database_size_bytes']->toArray(),
            'active_connections' => $metrics['active_connections']->toArray(),
            'replication_lag' => $replicationMetric->toArray(),
            'sessions' => $metrics['sessions'],
        ];
    }
}
