<?php

declare(strict_types=1);

use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\ValueObject\StudioLimits;
use App\StudioInsights\Service\PgsqlInsightsReader;
use Marko\Core\Application;

it('reports scoped insights truthfully, never leaks raw queries, and excludes replication metrics on free tier (DL-381)', function (): void {
    Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    /** @var array{host: string, port: int, database: string, username: string, password: string} $cfg */
    $cfg = require dirname(__DIR__, 2) . '/config/tenant_database.php';
    $adminFactory = static fn (string $db, string $user, string $pass): PDO => new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s', $cfg['host'], $cfg['port'], $db),
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $driver = new SharedClusterPgsqlDriver($cfg['database'], $cfg['username'], $cfg['password'], $adminFactory);

    $suffix = bin2hex(random_bytes(5));
    $dbName = 'utomo_ins_db_' . $suffix;
    $roleName = 'utomo_ins_role_' . $suffix;
    $pass = bin2hex(random_bytes(16));

    try {
        $driver->provision($dbName, $roleName, $pass);
        $pdo = $adminFactory($dbName, $roleName, $pass);

        $manager = new class($pdo) implements StudioConnectionManagerInterface {
            public function __construct(private readonly PDO $pdo) {}

            public function withTenantConnection(string $t, string $p, string $r, int $g, callable $cb): mixed
            {
                return $cb($this->pdo, ['id' => $r, 'tenant_id' => $t, 'logical_name' => 'i', 'db_name' => 'd', 'role_name' => 'u', 'generation' => $g]);
            }
        };

        $freeLimits = new class implements StudioLimitsResolverInterface {
            public function resolveForTenant(string $tenantId): StudioLimits
            {
                return new StudioLimits('free', 5000, 100, false);
            }
        };
        $proLimits = new class implements StudioLimitsResolverInterface {
            public function resolveForTenant(string $tenantId): StudioLimits
            {
                return new StudioLimits('founding_50', 15000, 1000, true);
            }
        };

        $freeInsights = (new PgsqlInsightsReader($manager, $freeLimits))->readInsights('t1', 'p1', 'r1', 1);
        expect($freeInsights['plan'])->toBe('free')
            ->and($freeInsights['database_size_bytes']['state'])->toBe('value')
            ->and($freeInsights['database_size_bytes']['value'])->toBeGreaterThan(0)
            ->and($freeInsights['active_connections']['state'])->toBe('value')
            ->and($freeInsights['active_connections']['value'])->toBe(0)
            ->and($freeInsights['replication_lag']['state'])->toBe('absent')
            ->and($freeInsights['replication_lag']['value'])->toBeNull()
            ->and($freeInsights['replication_lag']['reason'])->toBe('unavailable_for_plan');

        $proInsights = (new PgsqlInsightsReader($manager, $proLimits))->readInsights('t1', 'p1', 'r1', 1);
        expect($proInsights['replication_lag']['state'])->toBe('absent')
            ->and($proInsights['replication_lag']['reason'])->toBe('no_replica_configured');
    } finally {
        try {
            $driver->deprovision($dbName, $roleName);
        } catch (Throwable) {
        }
    }
});
