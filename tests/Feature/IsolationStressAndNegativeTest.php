<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Lifecycle\Service\DatabaseLifecycleService;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Exception\StudioConnectionException;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Provisioning\Service\StudioConnectionManager;
use App\Tenancy\Enum\MembershipRole;
use App\Tenancy\Exception\TenantAccessDeniedException;
use App\Tenancy\Service\TenantMembershipService;
use App\Tenancy\Service\TenantService;
use Marko\Core\Application;

it('maintains zero cross-tenant state leakage across 24 alternating tenant calls on real PostgreSQL', function (): void {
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

    $dbA = null;
    $roleA = null;
    $dbB = null;
    $roleB = null;

    try {
        runInRollback(function (PDO $pdo) use ($driver, $cfg, &$dbA, &$roleA, &$dbB, &$roleB): void {
            $conn = pdoConnectionAdapter($pdo);
            $qb = pdoQueryBuilderFactory($conn);
            $auth = new AuthService($conn, $conn);
            $tenancy = new TenantService($conn, $conn);
            $audit = new AuditLogger($conn, $tenancy);
            $signup = new SignupService($auth, $tenancy, $audit, $conn);
            $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $driver);

            $tenantA = $signup->signup('iso-a@utomo.test', 'very-strong-pass-123', 'Tenant A');
            $tenantB = $signup->signup('iso-b@utomo.test', 'very-strong-pass-123', 'Tenant B');

            $reqA = $coordinator->acceptProvisionRequest(
                $tenantA['tenant_id'],
                $tenantA['project_id'],
                $tenantA['principal_id'],
                'iso-db-a',
                'idem-iso-a',
            );
            $coordinator->executeProvisionIntent($reqA['intent_id']);

            $reqB = $coordinator->acceptProvisionRequest(
                $tenantB['tenant_id'],
                $tenantB['project_id'],
                $tenantB['principal_id'],
                'iso-db-b',
                'idem-iso-b',
            );
            $coordinator->executeProvisionIntent($reqB['intent_id']);

            $rowA = $qb->create()->table('database_resources')->select('db_name', 'role_name')->where('id', '=', $reqA['database_resource_id'])->first();
            $rowB = $qb->create()->table('database_resources')->select('db_name', 'role_name')->where('id', '=', $reqB['database_resource_id'])->first();
            $dbA = (string) $rowA['db_name'];
            $roleA = (string) $rowA['role_name'];
            $dbB = (string) $rowB['db_name'];
            $roleB = (string) $rowB['role_name'];

            $manager = new StudioConnectionManager(
                queryBuilder: $qb,
                transactions: $conn,
                membershipChecker: $tenancy,
                agentUsername: $cfg['username'],
                agentPassword: $cfg['password'],
                applicationName: 'utomo-studio-iso-test',
                connectionFactory: static fn (string $db, string $user, string $pass, string $app): PDO => new PDO(
                    sprintf('pgsql:host=%s;port=%d;dbname=%s;application_name=%s', $cfg['host'], $cfg['port'], $db, $app),
                    $user,
                    $pass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                ),
            );

            $targets = [
                [$tenantA, $reqA['database_resource_id'], $dbA, $roleA],
                [$tenantB, $reqB['database_resource_id'], $dbB, $roleB],
            ];

            for ($i = 0; $i < 24; $i++) {
                [$tenant, $resourceId, $expectedDb, $expectedRole] = $targets[$i % 2];
                $tempName = 'iso_tmp_a_only';

                $manager->withTenantConnection(
                    $tenant['tenant_id'],
                    $tenant['principal_id'],
                    $resourceId,
                    1,
                    function (PDO $tenantPdo) use ($expectedDb, $expectedRole, $i, $tempName): void {
                        $currentUser = (string) $tenantPdo->query('SELECT current_user')->fetchColumn();
                        $currentDb = (string) $tenantPdo->query('SELECT current_database()')->fetchColumn();
                        $searchPath = (string) $tenantPdo->query('SHOW search_path')->fetchColumn();
                        $statementTimeout = (string) $tenantPdo->query('SHOW statement_timeout')->fetchColumn();

                        expect($currentUser)->toBe($expectedRole);
                        expect($currentDb)->toBe($expectedDb);
                        expect($searchPath)->toBe('"$user", public');
                        expect($statementTimeout)->toBe('0');

                        // Verify temp tables created on tenant A never leak to subsequent calls or tenant B.
                        $exists = $tenantPdo->query("SELECT to_regclass('pg_temp.{$tempName}')")->fetchColumn();
                        expect($exists)->toBeNull();

                        if ($i % 2 === 0) {
                            $tenantPdo->exec("CREATE TEMP TABLE {$tempName} (v INT)");
                            $tenantPdo->exec("SET statement_timeout = '1234ms'");
                            $tenantPdo->exec('SET search_path TO pg_catalog');
                        }
                    },
                );
            }
        });
    } finally {
        if ($dbA !== null && $roleA !== null) {
            $driver->deprovision($dbA, $roleA);
        }
        if ($dbB !== null && $roleB !== null) {
            $driver->deprovision($dbB, $roleB);
        }
    }
});

it('denies cross-tenant operations across invitations, lifecycle, and studio without leaking target existence', function (): void {
    $driver = new SharedClusterPgsqlDriver(
        adminDatabase: 'postgres',
        adminUsername: 'utomo_tenant_admin',
        adminPassword: 'utomo_tenant_local_password',
        connectionFactory: static fn (): PDO => throw new RuntimeException('Should never hit tenant PG on denied cross-tenant call.'),
    );

    runInRollback(function (PDO $pdo) use ($driver): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $memberships = new TenantMembershipService($qb, $conn, $conn, $audit);
        $lifecycle = new DatabaseLifecycleService($qb, $conn, $tenancy, $audit, $driver);
        $manager = new StudioConnectionManager(
            queryBuilder: $qb,
            transactions: $conn,
            membershipChecker: $tenancy,
            agentUsername: 'utomo_studio_agent',
            agentPassword: 'secret',
            applicationName: 'utomo-studio',
            connectionFactory: static fn (): PDO => throw new RuntimeException('Should never connect.'),
        );

        $tenantA = $signup->signup('neg-a@utomo.test', 'very-strong-pass-123', 'Neg Tenant A');
        $tenantB = $signup->signup('neg-b@utomo.test', 'very-strong-pass-123', 'Neg Tenant B');

        $inviteA = $memberships->inviteMember($tenantA['principal_id'], $tenantA['tenant_id'], 'x@utomo.test', MembershipRole::Member);

        // Cross-tenant invitation / RBAC / ownership denial
        expect(fn () => $memberships->revokeInvitation($tenantB['principal_id'], $tenantA['tenant_id'], $inviteA['invitation_id']))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $memberships->revokeInvitation($tenantB['principal_id'], $tenantB['tenant_id'], $inviteA['invitation_id']))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $memberships->listMembers($tenantB['principal_id'], $tenantA['tenant_id']))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $memberships->updateMemberRole($tenantB['principal_id'], $tenantA['tenant_id'], $tenantA['principal_id'], MembershipRole::Member))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $memberships->transferOwnership($tenantB['principal_id'], $tenantA['tenant_id'], $tenantB['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Cross-tenant Studio denial
        expect(fn () => $manager->withTenantConnection($tenantA['tenant_id'], $tenantB['principal_id'], 'non-existent-id', 1, fn () => null))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $manager->withTenantConnection($tenantB['tenant_id'], $tenantB['principal_id'], 'non-existent-id', 1, fn () => null))
            ->toThrow(StudioConnectionException::class);

        // Cross-tenant lifecycle denial (suspend / resume / delete)
        expect(fn () => $lifecycle->suspend($tenantA['tenant_id'], $tenantB['principal_id'], 'db-a', 1))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $lifecycle->resume($tenantA['tenant_id'], $tenantB['principal_id'], 'db-a', 1))
            ->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $lifecycle->delete($tenantA['tenant_id'], $tenantB['principal_id'], 'db-a', 1))
            ->toThrow(TenantAccessDeniedException::class);
    });
});
