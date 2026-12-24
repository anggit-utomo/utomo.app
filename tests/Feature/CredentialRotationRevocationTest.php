<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Service\CredentialLifecycleService;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;
use Marko\Core\Exceptions\UnsupportedFeatureException;

function credentialTenantPdoFactory(): Closure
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

it('rotates and revokes credentials with real session termination, zero-session proof, and no plaintext password in audit or DB', function (): void {
    $factory = credentialTenantPdoFactory();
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
            $credentials = new CredentialLifecycleService($qb, $conn, $tenancy, $audit, $driver);

            $user = $signup->signup('rot@utomo.test', 'very-strong-pass-123', 'Rotation Tenant');
            $accepted = $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'rot-db',
                'idem-key-rot',
            );
            $provisioned = $coordinator->executeProvisionIntent($accepted['intent_id']);
            expect($provisioned['one_time_password'])->toBeString()->not->toBeEmpty();

            $resource = $qb->create()
                ->table('database_resources')
                ->select('db_name', 'role_name')
                ->where('id', '=', $accepted['database_resource_id'])
                ->first();
            $dbName = (string) $resource['db_name'];
            $roleName = (string) $resource['role_name'];

            // Open a real active connection with the initial one-time password
            $initialSession = $factory($dbName, $roleName, $provisioned['one_time_password']);
            expect((int) $initialSession->query('SELECT 1')->fetchColumn())->toBe(1);
            expect($driver->countActiveSessions($dbName, $roleName))->toBe(1);

            // First rotation terminates the initial live session and creates version 2
            $firstRotation = $credentials->rotate($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            expect($firstRotation['version'])->toBe(2);
            expect($firstRotation['terminated_sessions'])->toBe(1);
            expect($firstRotation['revocation_verified'])->toBeTrue();
            expect($firstRotation['active_sessions_after'])->toBe(0);
            expect(fn () => $initialSession->query('SELECT 1'))->toThrow(PDOException::class);

            // Immediately after rotate(), version 1 is revoked+verified while version 2 is active (unrevoked & unverified)
            $v1 = $qb->create()->table('credential_refs')->select('revoked_at', 'revocation_verified_at')->where('database_resource_id', '=', $accepted['database_resource_id'])->where('version', '=', 1)->first();
            $v2 = $qb->create()->table('credential_refs')->select('revoked_at', 'revocation_verified_at')->where('database_resource_id', '=', $accepted['database_resource_id'])->where('version', '=', 2)->first();
            expect($v1['revoked_at'])->not->toBeNull();
            expect($v1['revocation_verified_at'])->not->toBeNull();
            expect($v2['revoked_at'])->toBeNull();
            expect($v2['revocation_verified_at'])->toBeNull();

            $activeSession = $factory($dbName, $roleName, $firstRotation['one_time_password']);
            expect((int) $activeSession->query('SELECT 1')->fetchColumn())->toBe(1);
            expect($driver->countActiveSessions($dbName, $roleName))->toBe(1);

            // Second rotation must terminate the live session and invalidate the old password
            $secondRotation = $credentials->rotate($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            expect($secondRotation['version'])->toBe(3);
            expect($secondRotation['terminated_sessions'])->toBe(1);
            expect($secondRotation['active_sessions_after'])->toBe(0);
            expect($secondRotation['revocation_verified'])->toBeTrue();

            expect(fn () => $activeSession->query('SELECT 1'))->toThrow(PDOException::class);
            expect($driver->verifyConnectivity($dbName, $roleName, $firstRotation['one_time_password']))->toBeFalse();
            expect($driver->verifyConnectivity($dbName, $roleName, $secondRotation['one_time_password']))->toBeTrue();

            // Audit logs, credential_refs, and outcome_evidences must never contain plaintext passwords
            $allSecrets = [$provisioned['one_time_password'], $firstRotation['one_time_password'], $secondRotation['one_time_password']];
            $allAuditJson = json_encode($audit->listForTenant($user['tenant_id'], $user['principal_id']), JSON_THROW_ON_ERROR);
            $allCredRefsJson = json_encode($qb->create()->table('credential_refs')->where('database_resource_id', '=', $accepted['database_resource_id'])->get(), JSON_THROW_ON_ERROR);
            $allEvidenceJson = json_encode($qb->create()->table('outcome_evidences')->where('database_resource_id', '=', $accepted['database_resource_id'])->get(), JSON_THROW_ON_ERROR);
            foreach ($allSecrets as $secret) {
                expect($allAuditJson)->not->toContain($secret);
                expect($allCredRefsJson)->not->toContain($secret);
                expect($allEvidenceJson)->not->toContain($secret);
            }

            // Revoke while another real active connection is open
            $liveBeforeRevoke = $factory($dbName, $roleName, $secondRotation['one_time_password']);
            expect($driver->countActiveSessions($dbName, $roleName))->toBe(1);

            $revoked = $credentials->revoke($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
            expect($revoked['terminated_sessions'])->toBe(1);
            expect($revoked['active_sessions_after'])->toBe(0);
            expect($revoked['revocation_verified'])->toBeTrue();
            expect(fn () => $liveBeforeRevoke->query('SELECT 1'))->toThrow(PDOException::class);
            expect($driver->verifyConnectivity($dbName, $roleName, $secondRotation['one_time_password']))->toBeFalse();

            // All credential_refs rows should be revoked and revocation-verified
            $unverified = $qb->create()
                ->table('credential_refs')
                ->where('database_resource_id', '=', $accepted['database_resource_id'])
                ->whereNull('revocation_verified_at')
                ->count();
            expect($unverified)->toBe(0);

            $revocationEvidence = $qb->create()
                ->table('outcome_evidences')
                ->where('database_resource_id', '=', $accepted['database_resource_id'])
                ->where('evidence_type', '=', EvidenceType::RevocationVerified)
                ->count();
            expect($revocationEvidence)->toBeGreaterThanOrEqual(2);
        });
    } finally {
        if ($dbName !== null && $roleName !== null) {
            $driver->deprovision($dbName, $roleName);
        }
    }
});

it('leaves revocation_verified_at NULL when active sessions remain above zero', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);

        $lingeringDriver = new class implements ProvisioningDriverInterface {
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
                return 1;
            }

            public function setLoginEnabled(string $roleName, bool $enabled): void
            {
                throw UnsupportedFeatureException::forDriver('set_login_enabled', 'lingering-test-driver', 'Use SharedClusterPgsqlDriver.');
            }

            public function resourceExistsInCatalog(string $dbName, string $roleName): array
            {
                throw UnsupportedFeatureException::forDriver('resource_exists_in_catalog', 'lingering-test-driver', 'Use SharedClusterPgsqlDriver.');
            }

            public function deprovision(string $dbName, string $roleName): void
            {
                throw UnsupportedFeatureException::forDriver(
                    feature: 'deprovision',
                    driver: 'lingering-test-driver',
                    suggestion: 'Use SharedClusterPgsqlDriver when deprovisioning real databases.',
                );
            }
        };

        $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $lingeringDriver);
        $credentials = new CredentialLifecycleService($qb, $conn, $tenancy, $audit, $lingeringDriver);

        $user = $signup->signup('linger@utomo.test', 'very-strong-pass-123', 'Linger Tenant');
        $accepted = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'linger-db',
            'idem-key-linger',
        );
        $coordinator->executeProvisionIntent($accepted['intent_id']);

        // Both rotate() and revoke() must keep revocation_verified_at NULL while active sessions remain > 0
        $rotateResult = $credentials->rotate($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
        expect($rotateResult['revocation_verified'])->toBeFalse();
        expect($rotateResult['active_sessions_after'])->toBe(1);

        $result = $credentials->revoke($user['tenant_id'], $user['principal_id'], $accepted['database_resource_id'], 1);
        expect($result['revocation_verified'])->toBeFalse();
        expect($result['active_sessions_after'])->toBe(1);

        $credRef = $qb->create()
            ->table('credential_refs')
            ->select('revoked_at', 'revocation_verified_at')
            ->where('database_resource_id', '=', $accepted['database_resource_id'])
            ->first();
        expect($credRef['revoked_at'])->not->toBeNull();
        expect($credRef['revocation_verified_at'])->toBeNull();

        $evidenceCount = $qb->create()
            ->table('outcome_evidences')
            ->where('database_resource_id', '=', $accepted['database_resource_id'])
            ->where('evidence_type', '=', EvidenceType::RevocationVerified)
            ->count();
        expect($evidenceCount)->toBe(0);
    });
});
