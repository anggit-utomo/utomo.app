<?php

declare(strict_types=1);

use App\Audit\Exception\ForbiddenAuditMetadataException;
use App\Audit\Service\AuditLogger;
use App\Identity\Exception\AuthenticationException;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Tenancy\Exception\TenantAccessDeniedException;
use App\Tenancy\Service\TenantService;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\StatementInterface;
use Marko\Database\Connection\TransactionInterface;

function pdoConnectionAdapter(PDO $pdo): ConnectionInterface&TransactionInterface
{
    return new class($pdo) implements ConnectionInterface, TransactionInterface {
        private int $level = 0;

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
            throw UnsupportedFeatureException::forDriver(
                feature: 'prepare',
                driver: 'pgsql-test-adapter',
                suggestion: 'Use query() or execute() in feature test adapters.',
            );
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

        public function beginTransaction(): void
        {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $this->level = 1;

                return;
            }

            $this->level++;
            $this->pdo->exec('SAVEPOINT sp_' . $this->level);
        }

        public function commit(): void
        {
            if ($this->level <= 1) {
                $this->pdo->commit();
                $this->level = 0;

                return;
            }

            $this->pdo->exec('RELEASE SAVEPOINT sp_' . $this->level);
            $this->level--;
        }

        public function rollback(): void
        {
            if ($this->level <= 1) {
                $this->pdo->rollBack();
                $this->level = 0;

                return;
            }

            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_' . $this->level);
            $this->level--;
        }

        public function inTransaction(): bool
        {
            return $this->pdo->inTransaction();
        }

        public function transactionLevel(): int
        {
            return $this->level;
        }

        public function transaction(
            callable $callback,
            int $attempts = 1,
            int|Closure|null $backoff = null,
        ): mixed {
            $this->beginTransaction();

            try {
                $result = $callback();
                $this->commit();

                return $result;
            } catch (Throwable $exception) {
                $this->rollback();
                throw $exception;
            }
        }

        public function afterCommit(callable $callback): void
        {
            $callback();
        }

        public function afterRollback(callable $callback): void {}
    };
}

it('registers with Argon2id, auto-creates personal tenant + project, logs redacted audit, and revokes sessions immediately', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);

        $result = $signup->signup('dev@utomo.test', 'very-strong-pass-123', 'Dev Personal');

        // Argon2id password hash stored
        $hashRows = $conn->query('SELECT "password_hash" FROM "principals" WHERE "id" = :id', ['id' => $result['principal_id']]);
        expect((string) $hashRows[0]['password_hash'])->toStartWith('$argon2id$');

        // Valid login & invalid login (including unknown email timing guard path)
        expect($auth->verifyCredentials('dev@utomo.test', 'very-strong-pass-123'))->toBe($result['principal_id']);
        expect(fn () => $auth->verifyCredentials('dev@utomo.test', 'wrong-password'))
            ->toThrow(AuthenticationException::class);
        expect(fn () => $auth->verifyCredentials('missing@utomo.test', 'wrong-password'))
            ->toThrow(AuthenticationException::class);

        // Duplicate email & input validation guards
        expect(fn () => $auth->register('00000000-0000-4000-8000-000000000009', 'DEV@utomo.test', 'very-strong-pass-123'))
            ->toThrow(AuthenticationException::class, 'Unable to register');
        expect(fn () => $auth->register('00000000-0000-4000-8000-000000000002', 'not-an-email', 'very-strong-pass-123'))
            ->toThrow(AuthenticationException::class);
        expect(fn () => $auth->register('00000000-0000-4000-8000-000000000003', 'long@utomo.test', str_repeat('a', 129)))
            ->toThrow(AuthenticationException::class);
        expect(fn () => $auth->issueSession($result['principal_id'], 0))
            ->toThrow(AuthenticationException::class);

        // Email verification throws on missing principal and updates existing principal
        expect(fn () => $auth->markEmailVerified('00000000-0000-4000-8000-000000000099', new DateTimeImmutable()))
            ->toThrow(AuthenticationException::class, 'Principal was not found');
        $auth->markEmailVerified($result['principal_id'], new DateTimeImmutable('2026-12-24T12:00:00+00:00'));
        $verifiedRows = $conn->query('SELECT "email_verified_at" FROM "principals" WHERE "id" = :id', ['id' => $result['principal_id']]);
        expect($verifiedRows[0]['email_verified_at'])->not->toBeNull();

        // Active session resolves then immediately stops resolving on revoke while preserving revoked_at
        expect($auth->resolveActiveSession($result['session_id']))->toBe($result['principal_id']);
        $auth->revokeSession($result['session_id']);
        expect($auth->resolveActiveSession($result['session_id']))->toBeNull();
        $revokedRows = $conn->query(
            'SELECT "revoked_at" FROM "principal_sessions" WHERE "session_id" = :session_id',
            ['session_id' => $result['session_id']],
        );
        expect($revokedRows)->toHaveCount(1);
        expect($revokedRows[0]['revoked_at'])->not->toBeNull();

        // Redacted audit recorded
        $events = $audit->listForTenant($result['tenant_id'], $result['principal_id']);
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

it('isolates projects and audit events across tenants and blocks non-owner or last-owner deletion', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);

        $tenantA = $signup->signup('a@utomo.test', 'very-strong-pass-111', 'Tenant A');
        $tenantB = $signup->signup('b@utomo.test', 'very-strong-pass-222', 'Tenant B');

        // Tenant A can see its own default project
        expect($tenancy->listProjectsForMember($tenantA['principal_id'], $tenantA['tenant_id']))->toHaveCount(1);

        // Tenant A cannot list Tenant B's projects
        expect(fn () => $tenancy->listProjectsForMember($tenantA['principal_id'], $tenantB['tenant_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Tenant A can read its own audit events, and cannot read Tenant B's audit events
        $auditA = $audit->listForTenant($tenantA['tenant_id'], $tenantA['principal_id']);
        expect($auditA)->toHaveCount(1);
        expect($auditA[0]['tenant_id'])->toBe($tenantA['tenant_id']);

        expect(fn () => $audit->listForTenant($tenantB['tenant_id'], $tenantA['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Non-member cannot remove a member from Tenant B
        expect(fn () => $tenancy->removeMember($tenantA['principal_id'], $tenantB['tenant_id'], $tenantB['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Non-owner member cannot remove another member
        $conn->execute(
            'INSERT INTO "memberships" ("tenant_id", "principal_id", "role") VALUES (:tenant_id, :principal_id, :role)',
            ['tenant_id' => $tenantA['tenant_id'], 'principal_id' => $tenantB['principal_id'], 'role' => 'member'],
        );
        expect(fn () => $tenancy->removeMember($tenantB['principal_id'], $tenantA['tenant_id'], $tenantA['principal_id']))
            ->toThrow(TenantAccessDeniedException::class, 'Owner role is required');

        // Last owner removal is rejected as domain exception (backed by DB trigger)
        expect(fn () => $tenancy->removeMember($tenantA['principal_id'], $tenantA['tenant_id'], $tenantA['principal_id']))
            ->toThrow(TenantAccessDeniedException::class, 'Cannot remove or demote the last owner');
    });
});
