<?php

declare(strict_types=1);

use App\Audit\Exception\ForbiddenAuditMetadataException;
use App\Audit\Service\AuditLogger;
use App\Identity\Exception\AuthenticationException;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Tenancy\Exception\TenantAccessDeniedException;
use App\Tenancy\Service\TenantService;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\StatementInterface;

function pdoConnectionAdapter(PDO $pdo): ConnectionInterface
{
    return new class($pdo) implements ConnectionInterface {
        public function __construct(private readonly PDO $pdo) {}

        public function connect(): void {}

        public function disconnect(): void {}

        public function isConnected(): bool
        {
            return true;
        }

        public function query(string $sql, array $bindings = []): array
        {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($bindings);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        public function execute(string $sql, array $bindings = []): int
        {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($bindings);

            return $stmt->rowCount();
        }

        public function prepare(string $sql): StatementInterface
        {
            throw new RuntimeException('Not used in test adapter.');
        }

        public function lastInsertId(): int
        {
            return (int) $this->pdo->lastInsertId();
        }

        public function driverName(): string
        {
            return 'pgsql';
        }

        public function supportsReturning(): bool
        {
            return true;
        }

        public function quoteIdentifier(string $identifier): string
        {
            return '"' . $identifier . '"';
        }
    };
}

it('registers with Argon2id, auto-creates personal tenant + project, logs redacted audit, and revokes sessions immediately', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn);
        $tenancy = new TenantService($conn);
        $audit = new AuditLogger($conn);
        $signup = new SignupService($auth, $tenancy, $audit);

        $result = $signup->signup('dev@utomo.test', 'very-strong-pass-123', 'Dev Personal');

        // Argon2id password hash stored
        $hashRows = $conn->query('SELECT "password_hash" FROM "principals" WHERE "id" = :id', ['id' => $result['principal_id']]);
        expect((string) $hashRows[0]['password_hash'])->toStartWith('$argon2id$');

        // Valid login & invalid login
        expect($auth->verifyCredentials('dev@utomo.test', 'very-strong-pass-123'))->toBe($result['principal_id']);
        expect(fn () => $auth->verifyCredentials('dev@utomo.test', 'wrong-password'))
            ->toThrow(AuthenticationException::class);

        // Active session resolves then immediately stops resolving on revoke
        expect($auth->resolveActiveSession($result['session_id']))->toBe($result['principal_id']);
        $auth->revokeSession($result['session_id']);
        expect($auth->resolveActiveSession($result['session_id']))->toBeNull();

        // Redacted audit recorded
        $events = $audit->listForTenant($result['tenant_id']);
        expect($events)->toHaveCount(1);
        expect($events[0]['action'])->toBe('principal.signup');
        expect(strtolower((string) $events[0]['metadata_json']))->not->toContain('very-strong-pass-123');
        expect(array_keys((array) json_decode((string) $events[0]['metadata_json'], true, 512, JSON_THROW_ON_ERROR)))->not->toContain('password');

        // Reject forbidden metadata keys when writing
        expect(fn () => $audit->record(
            id: '00000000-0000-4000-8000-000000000001',
            tenantId: $result['tenant_id'],
            principalId: $result['principal_id'],
            action: 'db.query',
            targetType: 'database_resource',
            targetId: null,
            targetGeneration: null,
            outcome: 'succeeded',
            metadata: ['sql' => 'SELECT * FROM secret'],
        ))->toThrow(ForbiddenAuditMetadataException::class);
    });
});

it('isolates projects and audit events across tenants and blocks last-owner deletion', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn);
        $tenancy = new TenantService($conn);
        $audit = new AuditLogger($conn);
        $signup = new SignupService($auth, $tenancy, $audit);

        $tenantA = $signup->signup('a@utomo.test', 'very-strong-pass-111', 'Tenant A');
        $tenantB = $signup->signup('b@utomo.test', 'very-strong-pass-222', 'Tenant B');

        // Tenant A can see its own default project
        expect($tenancy->listProjectsForMember($tenantA['principal_id'], $tenantA['tenant_id']))->toHaveCount(1);

        // Tenant A cannot list Tenant B's projects
        expect(fn () => $tenancy->listProjectsForMember($tenantA['principal_id'], $tenantB['tenant_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Tenant A audit list does not include Tenant B's events
        $auditA = $audit->listForTenant($tenantA['tenant_id']);
        expect($auditA)->toHaveCount(1);
        expect($auditA[0]['tenant_id'])->toBe($tenantA['tenant_id']);

        // Last owner removal is rejected by the database trigger
        expect(fn () => $tenancy->removeMember($tenantA['tenant_id'], $tenantA['principal_id']))
            ->toThrow(PDOException::class, 'Cannot remove or demote the last owner');
    });
});
