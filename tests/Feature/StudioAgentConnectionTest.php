<?php

declare(strict_types=1);

use App\Audit\Contract\MembershipCheckerInterface;
use App\Audit\Service\AuditLogger;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Exception\StudioConnectionException;
use App\Provisioning\Service\HybridActivationObserver;
use App\Provisioning\Service\StudioConnectionManager;
use App\Provisioning\Service\StudioLimitsResolver;

function studioTestUuidV4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function studioMembershipChecker(): MembershipCheckerInterface
{
    return new class implements MembershipCheckerInterface {
        public function assertMembership(string $principalId, string $tenantId): void {}
    };
}

/**
 * @return array{host: string, port: int, database: string, username: string, password: string}
 */
function studioTenantAdminConfig(): array
{
    /** @var array{host: string, port: int, database: string, username: string, password: string} $config */
    $config = require dirname(__DIR__, 2) . '/config/tenant_database.php';

    return $config;
}

it('resolves free and founding_50 Studio limits truthfully (DL-381 Free replica exclusion)', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        /** @var array{limits: array{free: array{statement_timeout_ms: int, max_rows: int, replication_insights: bool}, founding_50: array{statement_timeout_ms: int, max_rows: int, replication_insights: bool}, pro: array{statement_timeout_ms: int, max_rows: int, replication_insights: bool}}} $studioCfg */
        $studioCfg = require dirname(__DIR__, 2) . '/config/studio.php';
        $resolver = new StudioLimitsResolver(
            $qb,
            $studioCfg['limits']['free'],
            $studioCfg['limits']['founding_50'],
            $studioCfg['limits']['pro'],
        );

        $freeTenantId = studioTestUuidV4();
        $foundingTenantId = studioTestUuidV4();
        $principalId = studioTestUuidV4();

        $qb->create()->table('principals')->insert([
            'id' => $principalId,
            'email' => 'studio-limits-' . substr($principalId, 0, 8) . '@example.test',
            'password_hash' => 'hash',
        ]);
        $qb->create()->table('tenants')->insert(['id' => $freeTenantId, 'kind' => 'personal', 'name' => 'Free']);
        $qb->create()->table('tenants')->insert(['id' => $foundingTenantId, 'kind' => 'personal', 'name' => 'F50']);
        $qb->create()->table('memberships')->insert(
            [
                'tenant_id' => $foundingTenantId,
                'principal_id' => $principalId,
                'role' => 'owner',
            ],
            primaryKey: 'tenant_id',
        );

        $freeLimits = $resolver->resolveForTenant($freeTenantId);
        expect($freeLimits->plan)->toBe('free')
            ->and($freeLimits->replicationInsights)->toBeFalse()
            ->and($freeLimits->maxRows)->toBe(100)
            ->and($freeLimits->statementTimeoutMs)->toBe(5000);

        $nextSlot = ((int) ($qb->create()->table('founding50_allocations')->max('slot_number') ?? 0)) + 1;
        $qb->create()->table('founding50_allocations')->insert([
            'id' => studioTestUuidV4(),
            'principal_id' => $principalId,
            'tenant_id' => $foundingTenantId,
            'slot_number' => $nextSlot,
            'status' => 'active',
            'consented_at' => new DateTimeImmutable('2026-12-25T00:00:00+00:00'),
        ]);

        $f50Limits = $resolver->resolveForTenant($foundingTenantId);
        expect($f50Limits->plan)->toBe('founding_50')
            ->and($f50Limits->replicationInsights)->toBeTrue()
            ->and($f50Limits->maxRows)->toBe(1000)
            ->and($f50Limits->statementTimeoutMs)->toBe(15000);
    });
});

it('provisions NOINHERIT studio agent, enforces SET ROLE, fails closed on stale/suspended state, and never triggers Activation', function (): void {
    $tenantCfg = studioTenantAdminConfig();
    $adminFactory = static function (string $db, string $user, string $pass) use ($tenantCfg): PDO {
        return new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $tenantCfg['host'], $tenantCfg['port'], $db),
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    };
    $studioFactory = static function (string $db, string $user, string $pass, string $appName) use ($tenantCfg): PDO {
        return new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s;application_name=%s', $tenantCfg['host'], $tenantCfg['port'], $db, $appName),
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    };

    $driver = new SharedClusterPgsqlDriver(
        adminDatabase: $tenantCfg['database'],
        adminUsername: $tenantCfg['username'],
        adminPassword: $tenantCfg['password'],
        connectionFactory: $adminFactory,
    );

    $suffix = bin2hex(random_bytes(5));
    $dbName = 'utomo_st_db_' . $suffix;
    $tenantRole = 'utomo_st_role_' . $suffix;
    $tenantPass = bin2hex(random_bytes(16));
    $agentRole = 'utomo_studio_agent';
    $agentPass = bin2hex(random_bytes(16));

    try {
        $driver->ensureStudioAgentRole($agentRole, $agentPass);
        $driver->provision($dbName, $tenantRole, $tenantPass);
        $driver->grantStudioAgent($dbName, $tenantRole, $agentRole);

        // Verify agent role attributes are strictly least-privilege and NOINHERIT.
        $adminPdo = $adminFactory($tenantCfg['database'], $tenantCfg['username'], $tenantCfg['password']);
        $roleRow = $adminPdo->query(
            "SELECT rolsuper, rolcreatedb, rolcreaterole, rolreplication, rolbypassrls, rolinherit FROM pg_roles WHERE rolname = 'utomo_studio_agent'",
        )->fetch(PDO::FETCH_ASSOC);

        expect($roleRow)->toBe([
            'rolsuper' => false,
            'rolcreatedb' => false,
            'rolcreaterole' => false,
            'rolreplication' => false,
            'rolbypassrls' => false,
            'rolinherit' => false,
        ]);

        runInRollback(function (PDO $pdo) use ($dbName, $tenantRole, $agentRole, $agentPass, $studioFactory, $driver): void {
            $conn = pdoConnectionAdapter($pdo);
            $qb = pdoQueryBuilderFactory($conn);

            $principalId = studioTestUuidV4();
            $tenantId = studioTestUuidV4();
            $otherTenantId = studioTestUuidV4();
            $projectId = studioTestUuidV4();
            $resourceId = studioTestUuidV4();

            $qb->create()->table('principals')->insert([
                'id' => $principalId,
                'email' => 'studio-conn-' . substr($principalId, 0, 8) . '@example.test',
                'password_hash' => 'hash',
            ]);
            $qb->create()->table('tenants')->insert(['id' => $tenantId, 'kind' => 'personal', 'name' => 'A']);
            $qb->create()->table('tenants')->insert(['id' => $otherTenantId, 'kind' => 'personal', 'name' => 'B']);
            $qb->create()->table('projects')->insert([
                'id' => $projectId,
                'tenant_id' => $tenantId,
                'name' => 'Studio Project',
            ]);
            $qb->create()->table('database_resources')->insert([
                'id' => $resourceId,
                'tenant_id' => $tenantId,
                'project_id' => $projectId,
                'logical_name' => 'studio-test',
                'db_name' => $dbName,
                'role_name' => $tenantRole,
                'generation' => 1,
                'status' => DatabaseResourceStatus::Ready,
            ]);

            $manager = new StudioConnectionManager(
                queryBuilder: $qb,
                transactions: $conn,
                membershipChecker: studioMembershipChecker(),
                agentUsername: $agentRole,
                agentPassword: $agentPass,
                applicationName: 'utomo-studio',
                connectionFactory: $studioFactory,
            );

            $identity = $manager->withTenantConnection(
                tenantId: $tenantId,
                principalId: $principalId,
                databaseResourceId: $resourceId,
                generation: 1,
                callback: static function (PDO $tenantPdo): array {
                    /** @var array{current_user: string, session_user: string, app_name: string} $row */
                    $row = $tenantPdo->query(
                        'SELECT current_user, session_user, current_setting(\'application_name\') AS app_name',
                    )->fetch(PDO::FETCH_ASSOC);

                    return $row;
                },
            );

            expect($identity['current_user'])->toBe($tenantRole)
                ->and($identity['session_user'])->toBe($agentRole)
                ->and($identity['app_name'])->toBe('utomo-studio');

            // Studio activity must never trigger Activation.
            $observer = new HybridActivationObserver($qb, $conn, new AuditLogger($conn, studioMembershipChecker()));
            expect($observer->observeConnectionEvent($dbName, $tenantRole, 'utomo-studio', 'pg_stat_activity'))->toBeFalse();
            expect($observer->observeConnectionEvent($dbName, $agentRole, 'psql', 'pg_stat_activity'))->toBeFalse();

            // Fail closed on wrong tenant or stale generation.
            expect(fn () => $manager->withTenantConnection($otherTenantId, $principalId, $resourceId, 1, static fn () => true))
                ->toThrow(StudioConnectionException::class);
            expect(fn () => $manager->withTenantConnection($tenantId, $principalId, $resourceId, 2, static fn () => true))
                ->toThrow(StudioConnectionException::class);

            // Fail closed when resource is suspended.
            $qb->create()->table('database_resources')
                ->where('id', '=', $resourceId)
                ->update(['status' => DatabaseResourceStatus::Suspended]);
            expect(fn () => $manager->withTenantConnection($tenantId, $principalId, $resourceId, 1, static fn () => true))
                ->toThrow(StudioConnectionException::class);

            // Revoke grant removes connect/role access cleanly.
            $driver->revokeStudioAgent($dbName, $tenantRole, $agentRole);
            expect(fn () => $studioFactory($dbName, $agentRole, $agentPass, 'utomo-studio'))
                ->toThrow(PDOException::class);
        });
    } finally {
        try {
            $driver->revokeStudioAgent($dbName, $tenantRole, $agentRole);
        } catch (Throwable) {
        }
        try {
            $driver->deprovision($dbName, $tenantRole);
        } catch (Throwable) {
        }
    }
});
