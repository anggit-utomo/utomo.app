<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\ValueObject\StudioLimits;
use App\StudioData\Exception\StudioDataException;
use App\StudioData\Service\PgsqlDataBrowser;
use Marko\Core\Application;
use Marko\Core\Exceptions\UnsupportedFeatureException;

it('allows keyed mutations, blocks mutations on tables without stable unique keys, and omits raw row values from audit', function (): void {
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
    $dbName = 'utomo_dat_db_' . $suffix;
    $roleName = 'utomo_dat_role_' . $suffix;
    $pass = bin2hex(random_bytes(16));

    try {
        $driver->provision($dbName, $roleName, $pass);
        $pdo = $adminFactory($dbName, $roleName, $pass);
        $pdo->exec('CREATE TABLE items (id SERIAL PRIMARY KEY, secret_note TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE unkeyed_log (message TEXT)');
        $pdo->exec("INSERT INTO unkeyed_log (message) VALUES ('hello')");
        $pdo->exec('CREATE TABLE expr_unique (tenant_code TEXT NOT NULL, email TEXT)');
        $pdo->exec('CREATE UNIQUE INDEX idx_expr_unique ON expr_unique (tenant_code, lower(email))');

        $manager = new class($pdo) implements StudioConnectionManagerInterface {
            public function __construct(private readonly PDO $pdo) {}

            public function withTenantConnection(string $t, string $p, string $r, int $g, callable $cb): mixed
            {
                return $cb($this->pdo, ['id' => $r, 'tenant_id' => $t, 'logical_name' => 'd', 'db_name' => 'd', 'role_name' => 'u', 'generation' => $g]);
            }
        };

        $limits = new class implements StudioLimitsResolverInterface {
            public function resolveForTenant(string $tenantId): StudioLimits
            {
                return new StudioLimits('free', 5000, 2, false);
            }
        };

        $audits = [];
        $audit = new class($audits) implements AuditLoggerInterface {
            /** @param array<int, array<string, mixed>> $audits */
            public function __construct(private array &$audits) {}

            public function record(string $id, string $tenantId, ?string $principalId, string $action, string $targetType, ?string $targetId, ?int $targetGeneration, string $outcome, array $metadata = []): void
            {
                $this->audits[] = compact('action', 'metadata');
            }

            public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array
            {
                throw UnsupportedFeatureException::forDriver('listForTenant', 'studio-data-test', 'Not used.');
            }

            public function assertAllowlistedMetadata(array $metadata): array
            {
                return $metadata;
            }
        };

        $browser = new PgsqlDataBrowser($manager, $limits, $audit);

        // Keyed table allows insert/update/delete.
        $browser->insertRow('t1', 'p1', 'r1', 1, 'public', 'items', ['secret_note' => 'TOP_SECRET_VALUE']);
        $page = $browser->browseRows('t1', 'p1', 'r1', 1, 'public', 'items', 50);
        expect($page['read_only'])->toBeFalse()
            ->and($page['key_columns'])->toBe(['id'])
            ->and($page['rows'])->toHaveCount(1);

        $browser->updateRow('t1', 'p1', 'r1', 1, 'public', 'items', ['id' => 1], ['secret_note' => 'UPDATED_SECRET']);
        $browser->deleteRow('t1', 'p1', 'r1', 1, 'public', 'items', ['id' => 1]);

        // Unkeyed table is strictly read-only.
        $unkeyed = $browser->browseRows('t1', 'p1', 'r1', 1, 'public', 'unkeyed_log');
        expect($unkeyed['read_only'])->toBeTrue();
        expect(fn () => $browser->updateRow('t1', 'p1', 'r1', 1, 'public', 'unkeyed_log', ['message' => 'hello'], ['message' => 'bye']))
            ->toThrow(StudioDataException::class);
        expect(fn () => $browser->deleteRow('t1', 'p1', 'r1', 1, 'public', 'unkeyed_log', ['message' => 'hello']))
            ->toThrow(StudioDataException::class);

        // Expression-based unique index must NOT be treated as a stable unique row key.
        $exprTable = $browser->browseRows('t1', 'p1', 'r1', 1, 'public', 'expr_unique');
        expect($exprTable['read_only'])->toBeTrue()
            ->and($exprTable['key_columns'])->toBe([]);

        // Audit metadata never leaks raw row values.
        $auditJson = json_encode($audits, JSON_THROW_ON_ERROR);
        expect($auditJson)->not->toContain('TOP_SECRET_VALUE')
            ->and($auditJson)->not->toContain('UPDATED_SECRET');
    } finally {
        try {
            $driver->deprovision($dbName, $roleName);
        } catch (Throwable) {
        }
    }
});
