<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Service\HybridActivationObserver;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;

function activationTenantPdoFactory(): Closure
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

it('records external_activation exactly once per generation from log_connections or pg_stat_activity and ignores probes/Studio', function (): void {
    $factory = activationTenantPdoFactory();
    $driver = new SharedClusterPgsqlDriver(
        adminDatabase: 'postgres',
        adminUsername: 'utomo_tenant_admin',
        adminPassword: 'utomo_tenant_local_password',
        connectionFactory: $factory,
    );

    $dbName = null;
    $roleName = null;

    try {
        runInRollback(function (PDO $pdo) use ($driver, $factory, &$dbName, &$roleName): void {
            $conn = pdoConnectionAdapter($pdo);
            $qb = pdoQueryBuilderFactory($conn);
            $auth = new AuthService($conn, $conn);
            $tenancy = new TenantService($conn, $conn);
            $audit = new AuditLogger($conn, $tenancy);
            $signup = new SignupService($auth, $tenancy, $audit, $conn);
            $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $driver);
            $observer = new HybridActivationObserver($qb, $conn, $audit);

            $user = $signup->signup('act@utomo.test', 'very-strong-pass-123', 'Activation Tenant');
            $accepted = $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'act-db',
                'idem-key-act',
            );
            $provisioned = $coordinator->executeProvisionIntent($accepted['intent_id']);

            $resource = $qb->create()
                ->table('database_resources')
                ->select('db_name', 'role_name')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            $dbName = (string) $resource['db_name'];
            $roleName = (string) $resource['role_name'];

            // Excluded probe & Studio connections never trigger Activation
            expect($observer->observeConnectionEvent($dbName, 'utomo_tenant_admin', 'psql', 'pg_stat_activity'))->toBeFalse();
            expect($observer->observeConnectionEvent($dbName, $roleName, 'utomo-studio', 'log_connections'))->toBeFalse();
            expect($observer->observeConnectionEvent($dbName, $roleName, 'utomo-health-probe', 'log_connections'))->toBeFalse();

            $afterExcluded = $qb->create()
                ->table('database_resources')
                ->select('activated_at')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            expect($afterExcluded['activated_at'])->toBeNull();

            // Short-lived external log_connections authorization triggers Activation once
            $logLine = sprintf(
                '2026-12-25 00:15:00 UTC [42] LOG:  connection authorized: user=%s database=%s application_name=customer-api SSL enabled',
                $roleName,
                $dbName,
            );
            expect($observer->parseAndObserveLogLine($logLine))->toBeTrue();

            // Repeated log line or real pg_stat_activity poll must NOT create duplicate external_activation evidence
            expect($observer->parseAndObserveLogLine($logLine))->toBeFalse();

            $externalPdo = $factory($dbName, $roleName, $provisioned['one_time_password']);
            $externalPdo->exec("SET application_name = 'customer-worker'");
            $admin = $factory('postgres', 'utomo_tenant_admin', 'utomo_tenant_local_password');
            $stmt = $admin->prepare('SELECT datname, usename, application_name FROM pg_stat_activity WHERE datname = :db_name');
            $stmt->execute(['db_name' => $dbName]);
            /** @var list<array{datname?: string|null, usename?: string|null, application_name?: string|null}> $sessions */
            $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

            expect($observer->pollActiveSessions($sessions))->toBe(0);

            $evidenceCount = $qb->create()
                ->table('outcome_evidences')
                ->where('database_resource_id', '=', $accepted['database_resource_id'])
                ->where('generation', '=', 1)
                ->where('evidence_type', '=', EvidenceType::ExternalActivation)
                ->count();
            expect($evidenceCount)->toBe(1);

            $activatedRow = $qb->create()
                ->table('database_resources')
                ->select('activated_at')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            expect($activatedRow['activated_at'])->not->toBeNull();

            $events = $audit->listForTenant($user['tenant_id'], $user['principal_id']);
            expect(array_column($events, 'action'))->toContain('database.activated');
            expect(json_encode($events, JSON_THROW_ON_ERROR))->not->toContain($provisioned['one_time_password']);
        });
    } finally {
        if ($dbName !== null && $roleName !== null) {
            $driver->deprovision($dbName, $roleName);
        }
    }
});
