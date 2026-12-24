<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Enum\OperationIntentStatus;
use App\Provisioning\Exception\ProvisioningException;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;

function tenantPlanePdoFactory(): Closure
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

function noopProvisioningDriver(): ProvisioningDriverInterface
{
    return new class implements ProvisioningDriverInterface {
        public function provision(string $dbName, string $roleName, string $password): void {}

        public function verifyConnectivity(string $dbName, string $roleName, string $password): bool
        {
            return true;
        }

        public function rotatePassword(string $roleName, string $newPassword): void {}

        public function terminateActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function countActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function setLoginEnabled(string $roleName, bool $enabled): void {}

        public function resourceExistsInCatalog(string $dbName, string $roleName): array
        {
            return ['database_exists' => false, 'role_exists' => false];
        }

        public function deprovision(string $dbName, string $roleName): void {}
    };
}

it('replays identical idempotency requests and returns 409 conflict on payload mismatch', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, noopProvisioningDriver());

        $user = $signup->signup('idem@utomo.test', 'very-strong-pass-123', 'Idem Tenant');

        $first = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'app-db',
            'idem-key-001',
        );

        expect($first['http_status'])->toBe(202);
        expect($first['replayed'])->toBeFalse();
        expect($first['status'])->toBe(OperationIntentStatus::Accepted->value);
        expect($first['safe_to_redispatch'])->toBeFalse();

        // Same key + same payload replays the exact same Operation Intent
        $replay = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'app-db',
            'idem-key-001',
        );

        expect($replay['http_status'])->toBe(202);
        expect($replay['replayed'])->toBeTrue();
        expect($replay['intent_id'])->toBe($first['intent_id']);
        expect($replay['database_resource_id'])->toBe($first['database_resource_id']);

        // Same key + different payload throws 409 Conflict with structured httpStatus
        try {
            $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'different-db',
                'idem-key-001',
            );
            $this->fail('Expected ProvisioningException::idempotencyConflict().');
        } catch (ProvisioningException $exception) {
            expect($exception->httpStatus)->toBe(409);
            expect($exception->getMessage())->toContain('409 Conflict');
        }
    });
});

it('sets outcome_unknown and blocks blind retry on ambiguous driver failure', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);

        $attempts = 0;
        $failingDriver = new class($attempts) implements ProvisioningDriverInterface {
            public function __construct(private int &$attempts) {}

            public function provision(string $dbName, string $roleName, string $password): void
            {
                $this->attempts++;
                throw new RuntimeException('Simulated network timeout during CREATE DATABASE.');
            }

            public function verifyConnectivity(string $dbName, string $roleName, string $password): bool
            {
                return false;
            }

            public function rotatePassword(string $roleName, string $newPassword): void {}

            public function terminateActiveSessions(string $dbName, string $roleName): int
            {
                return 0;
            }

            public function countActiveSessions(string $dbName, string $roleName): int
            {
                return 0;
            }

            public function setLoginEnabled(string $roleName, bool $enabled): void {}

            public function resourceExistsInCatalog(string $dbName, string $roleName): array
            {
                return ['database_exists' => false, 'role_exists' => false];
            }

            public function deprovision(string $dbName, string $roleName): void {}
        };

        $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $failingDriver);
        $user = $signup->signup('ambig@utomo.test', 'very-strong-pass-123', 'Ambig Tenant');

        $accepted = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'timeout-db',
            'idem-key-timeout',
        );

        $outcome = $coordinator->executeProvisionIntent($accepted['intent_id']);
        expect($outcome['intent_status'])->toBe(OperationIntentStatus::OutcomeUnknown->value);
        expect($outcome['resource_status'])->toBe(DatabaseResourceStatus::Unknown->value);
        expect($outcome['safe_to_redispatch'])->toBeFalse();
        expect($attempts)->toBe(1);

        // Blind redispatch is rejected without invoking the driver again
        expect(fn () => $coordinator->executeProvisionIntent($accepted['intent_id']))
            ->toThrow(ProvisioningException::class, 'cannot be redispatched automatically');
        expect($attempts)->toBe(1);

        $events = $audit->listForTenant($user['tenant_id'], $user['principal_id']);
        expect(array_column($events, 'action'))->toContain('database.provision_outcome_unknown');
    });
});

it('provisions a dedicated least-privilege database on tenant_plane_pg with PUBLIC revoked and records provision_verified evidence', function (): void {
    $factory = tenantPlanePdoFactory();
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

            $user = $signup->signup('prov@utomo.test', 'very-strong-pass-123', 'Prov Tenant');
            $accepted = $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'real-db',
                'idem-key-real',
            );

            $resource = $qb->create()
                ->table('database_resources')
                ->select('db_name', 'role_name')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            $dbName = (string) $resource['db_name'];
            $roleName = (string) $resource['role_name'];

            $completed = $coordinator->executeProvisionIntent($accepted['intent_id']);
            expect($completed['intent_status'])->toBe(OperationIntentStatus::Succeeded->value);
            expect($completed['resource_status'])->toBe(DatabaseResourceStatus::Ready->value);

            // Verify PUBLIC has NO CONNECT privilege on the provisioned database
            $admin = $factory('postgres', 'utomo_tenant_admin', 'utomo_tenant_local_password');
            $publicCheck = $admin->prepare("SELECT has_database_privilege('public', :db_name, 'CONNECT') AS can_connect");
            $publicCheck->execute(['db_name' => $dbName]);
            expect((bool) $publicCheck->fetchColumn())->toBeFalse();

            // Verify PUBLIC has NO USAGE or CREATE privilege on schema public inside the new database
            $tenantDbAdmin = $factory($dbName, 'utomo_tenant_admin', 'utomo_tenant_local_password');
            $publicSchemaUsage = $tenantDbAdmin->query("SELECT has_schema_privilege('public', 'public', 'USAGE')");
            expect((bool) $publicSchemaUsage->fetchColumn())->toBeFalse();
            $publicSchemaCreate = $tenantDbAdmin->query("SELECT has_schema_privilege('public', 'public', 'CREATE')");
            expect((bool) $publicSchemaCreate->fetchColumn())->toBeFalse();

            // Verify initial credential_refs row was recorded (version 1, unrevoked, no plaintext password)
            $credRef = $qb->create()
                ->table('credential_refs')
                ->select('generation', 'version', 'revoked_at')
                ->where('database_resource_id', '=', $accepted['database_resource_id'])
                ->first();
            expect($credRef)->not->toBeNull();
            expect((int) $credRef['generation'])->toBe(1);
            expect((int) $credRef['version'])->toBe(1);
            expect($credRef['revoked_at'])->toBeNull();

            // Verify tenant role has strictly least-privilege flags
            $roleCheck = $admin->prepare('SELECT rolsuper, rolcreatedb, rolcreaterole, rolbypassrls FROM pg_roles WHERE rolname = :role_name');
            $roleCheck->execute(['role_name' => $roleName]);
            $flags = $roleCheck->fetch(PDO::FETCH_ASSOC);
            expect((bool) $flags['rolsuper'])->toBeFalse();
            expect((bool) $flags['rolcreatedb'])->toBeFalse();
            expect((bool) $flags['rolcreaterole'])->toBeFalse();
            expect((bool) $flags['rolbypassrls'])->toBeFalse();

            // Verify provision_verified outcome evidence was written
            $evidence = $qb->create()
                ->table('outcome_evidences')
                ->select('evidence_type')
                ->where('database_resource_id', '=', $accepted['database_resource_id'])
                ->where('generation', '=', 1)
                ->first();
            expect($evidence)->not->toBeNull();
            expect((string) $evidence['evidence_type'])->toBe(EvidenceType::ProvisionVerified->value);
        });
    } finally {
        if ($dbName !== null && $roleName !== null) {
            $driver->deprovision($dbName, $roleName);
        }
    }
});
