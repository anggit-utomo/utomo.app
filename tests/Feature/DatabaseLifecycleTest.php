<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Lifecycle\Exception\LifecycleException;
use App\Lifecycle\Service\DatabaseLifecycleService;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;

function lifecycleTenantPdoFactory(): Closure
{
    $host = '127.0.0.1';
    $port = 5434;

    return static function (string $database, string $username, string $password) use ($host, $port): PDO {
        return new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database),
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    };
}

it('suspends, resumes, and deletes a real tenant_plane_pg database with verified catalog reclamation', function (): void {
    $factory = lifecycleTenantPdoFactory();
    $driver = new SharedClusterPgsqlDriver(
        adminDatabase: 'postgres',
        adminUsername: 'utomo_tenant_admin',
        adminPassword: 'utomo_tenant_local_password',
        connectionFactory: $factory,
    );

    $dbName = null;
    $roleName = null;
    $deleted = false;

    try {
        runInRollback(function (PDO $pdo) use ($driver, $factory, &$dbName, &$roleName, &$deleted): void {
            $conn = pdoConnectionAdapter($pdo);
            $qb = pdoQueryBuilderFactory($conn);
            $auth = new AuthService($conn, $conn);
            $tenancy = new TenantService($conn, $conn);
            $audit = new AuditLogger($conn, $tenancy);
            $signup = new SignupService($auth, $tenancy, $audit, $conn);
            $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $driver);
            $lifecycle = new DatabaseLifecycleService($qb, $conn, $tenancy, $audit, $driver);

            $user = $signup->signup('life@utomo.test', 'very-strong-pass-123', 'Lifecycle Tenant');
            $accepted = $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'life-db',
                'idem-key-life',
            );
            $provisioned = $coordinator->executeProvisionIntent($accepted['intent_id']);

            $resource = $qb->create()
                ->table('database_resources')
                ->select('db_name', 'role_name')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            $dbName = (string) $resource['db_name'];
            $roleName = (string) $resource['role_name'];

            // Open a real active session then suspend
            $liveSession = $factory($dbName, $roleName, $provisioned['one_time_password']);
            expect($driver->countActiveSessions($dbName, $roleName))->toBe(1);

            $suspended = $lifecycle->suspend($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            expect($suspended['status'])->toBe(DatabaseResourceStatus::Suspended->value);
            expect($suspended['terminated_sessions'])->toBe(1);
            expect($suspended['active_sessions_after'])->toBe(0);
            expect(fn () => $liveSession->query('SELECT 1'))->toThrow(PDOException::class);
            expect($driver->verifyConnectivity($dbName, $roleName, $provisioned['one_time_password']))->toBeFalse();

            // Resume restores login
            $resumed = $lifecycle->resume($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            expect($resumed['status'])->toBe(DatabaseResourceStatus::Ready->value);
            expect($driver->verifyConnectivity($dbName, $roleName, $provisioned['one_time_password']))->toBeTrue();

            // Open another active session then delete with verified physical reclamation
            $liveBeforeDelete = $factory($dbName, $roleName, $provisioned['one_time_password']);
            $result = $lifecycle->delete($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            $deleted = true;

            expect($result['status'])->toBe(DatabaseResourceStatus::Deleted->value);
            expect($result['reclamation_verified'])->toBeTrue();
            expect($result['terminated_sessions'])->toBe(1);
            expect(fn () => $liveBeforeDelete->query('SELECT 1'))->toThrow(PDOException::class);

            $catalog = $driver->resourceExistsInCatalog($dbName, $roleName);
            expect($catalog['database_exists'])->toBeFalse();
            expect($catalog['role_exists'])->toBeFalse();

            // Cannot resume a deleted database
            expect(fn () => $lifecycle->resume($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1))
                ->toThrow(LifecycleException::class);

            $actions = array_column($audit->listForTenant($user['tenant_id'], $user['principal_id']), 'action');
            expect($actions)->toContain('database.suspended');
            expect($actions)->toContain('database.resumed');
            expect($actions)->toContain('database.deleted');
        });
    } finally {
        if (!$deleted && $dbName !== null && $roleName !== null) {
            $driver->deprovision($dbName, $roleName);
        }
    }
});
