<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\ValueObject\StudioLimits;
use App\StudioSql\Enum\SqlExecutionMode;
use App\StudioSql\Exception\StudioSqlException;
use App\StudioSql\Service\PgsqlSqlWorkspace;
use Marko\Core\Application;
use Marko\Core\Exceptions\UnsupportedFeatureException;

it('enforces read_only at PostgreSQL level, rejects multi-statement SQL, respects timeout/row caps, and redacts audit', function (): void {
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
    $dbName = 'utomo_sql_db_' . $suffix;
    $roleName = 'utomo_sql_role_' . $suffix;
    $pass = bin2hex(random_bytes(16));

    try {
        $driver->provision($dbName, $roleName, $pass);
        $pdo = $adminFactory($dbName, $roleName, $pass);

        $manager = new class($pdo) implements StudioConnectionManagerInterface {
            public function __construct(private readonly PDO $pdo) {}

            public function withTenantConnection(string $t, string $p, string $r, int $g, callable $cb): mixed
            {
                return $cb($this->pdo, ['id' => $r, 'tenant_id' => $t, 'logical_name' => 'q', 'db_name' => 'd', 'role_name' => 'u', 'generation' => $g]);
            }
        };

        $limits = new class implements StudioLimitsResolverInterface {
            public function resolveForTenant(string $tenantId): StudioLimits
            {
                return new StudioLimits('free', 500, 2, false);
            }
        };

        $audits = [];
        $audit = new class($audits) implements AuditLoggerInterface {
            /** @param array<int, array<string, mixed>> $audits */
            public function __construct(private array &$audits) {}

            public function record(string $id, string $tenantId, ?string $principalId, string $action, string $targetType, ?string $targetId, ?int $targetGeneration, string $outcome, array $metadata = []): void
            {
                $this->audits[] = compact('action', 'outcome', 'metadata');
            }

            public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array
            {
                throw UnsupportedFeatureException::forDriver('listForTenant', 'studio-sql-test', 'Not used.');
            }

            public function assertAllowlistedMetadata(array $metadata): array
            {
                return $metadata;
            }
        };

        $workspace = new PgsqlSqlWorkspace($manager, $limits, $audit);

        // Multi-statement rejected loudly.
        expect(fn () => $workspace->execute('t1', 'p1', 'r1', 1, 'SELECT 1; SELECT 2'))
            ->toThrow(StudioSqlException::class);

        // Semicolon inside string literal is allowed.
        $litRes = $workspace->execute('t1', 'p1', 'r1', 1, "SELECT 'a;b;c' AS txt");
        expect($litRes['rows'][0]['txt'])->toBe('a;b;c');

        // Semicolon inside nested PostgreSQL block comments is allowed.
        $nestedCommentRes = $workspace->execute('t1', 'p1', 'r1', 1, 'SELECT /* outer /* inner ; */ still comment ; */ 42 AS num');
        expect((int) $nestedCommentRes['rows'][0]['num'])->toBe(42);

        // Default read_only blocks DDL/DML at PostgreSQL level (SQLSTATE 25006).
        expect(fn () => $workspace->execute('t1', 'p1', 'r1', 1, 'CREATE TABLE nope (id INT)'))
            ->toThrow(StudioSqlException::class);

        // Explicit read_write succeeds.
        $workspace->execute('t1', 'p1', 'r1', 1, 'CREATE TABLE notes (id INT, body TEXT)', SqlExecutionMode::ReadWrite);
        $workspace->execute('t1', 'p1', 'r1', 1, "INSERT INTO notes VALUES (1, 'SECRET_ROW_1'), (2, 'SECRET_ROW_2'), (3, 'SECRET_ROW_3')", SqlExecutionMode::ReadWrite);

        // Row cap truncates truthfully.
        $selectRes = $workspace->execute('t1', 'p1', 'r1', 1, 'SELECT id, body FROM notes ORDER BY id');
        expect($selectRes['row_count'])->toBe(2)
            ->and($selectRes['truncated'])->toBeTrue();

        // statement_timeout enforced (SQLSTATE 57014).
        expect(fn () => $workspace->execute('t1', 'p1', 'r1', 1, 'SELECT pg_sleep(2)'))
            ->toThrow(StudioSqlException::class);

        // Audit logs contain statement_sha256 and never raw SQL or row values.
        $auditJson = json_encode($audits, JSON_THROW_ON_ERROR);
        expect($auditJson)->toContain('statement_sha256')
            ->and($auditJson)->not->toContain('SECRET_ROW_1')
            ->and($auditJson)->not->toContain('CREATE TABLE notes')
            ->and($auditJson)->not->toContain('pg_sleep');
    } finally {
        try {
            $driver->deprovision($dbName, $roleName);
        } catch (Throwable) {
        }
    }
});
