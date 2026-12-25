<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\StudioExplorer\Exception\StudioExplorerException;
use App\StudioExplorer\Service\PgsqlSchemaExplorer;
use Marko\Core\Exceptions\UnsupportedFeatureException;

/**
 * @param Closure(PDO $pdo): void $callback
 */
function withScopedTenantDb(callable $callback): void
{
    static $booted = false;
    if (!$booted) {
        \Marko\Core\Application::boot(dirname(__DIR__, 2));
        restore_error_handler();
        restore_exception_handler();
        $booted = true;
    }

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
    $dbName = 'utomo_exp_db_' . $suffix;
    $roleName = 'utomo_exp_role_' . $suffix;
    $pass = bin2hex(random_bytes(16));

    try {
        $driver->provision($dbName, $roleName, $pass);
        $pdo = $adminFactory($dbName, $roleName, $pass);
        $callback($pdo);
    } finally {
        try {
            $driver->deprovision($dbName, $roleName);
        } catch (Throwable) {
        }
    }
}

it('lists user schemas, objects, and table metadata while blocking system schemas', function (): void {
    withScopedTenantDb(function (PDO $pdo): void {
        $pdo->exec('CREATE TABLE orders (id SERIAL PRIMARY KEY, code VARCHAR(32) NOT NULL UNIQUE, amount INT NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE VIEW active_orders AS SELECT id, code FROM orders WHERE amount > 0');

        $manager = new class($pdo) implements StudioConnectionManagerInterface {
            public function __construct(private readonly PDO $pdo) {}

            public function withTenantConnection(
                string $tenantId,
                string $principalId,
                string $databaseResourceId,
                int $generation,
                callable $callback,
            ): mixed {
                return $callback($this->pdo, [
                    'id' => $databaseResourceId,
                    'tenant_id' => $tenantId,
                    'logical_name' => 'exp-test',
                    'db_name' => 'test_db',
                    'role_name' => 'test_role',
                    'generation' => $generation,
                ]);
            }
        };

        $recorded = [];
        $audit = new class($recorded) implements AuditLoggerInterface {
            /** @param array<int, array<string, mixed>> $recorded */
            public function __construct(private array &$recorded) {}

            public function record(string $id, string $tenantId, ?string $principalId, string $action, string $targetType, ?string $targetId, ?int $targetGeneration, string $outcome, array $metadata = []): void
            {
                $this->recorded[] = compact('action', 'outcome', 'metadata');
            }

            public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array
            {
                throw UnsupportedFeatureException::forDriver('listForTenant', 'studio-explorer-test', 'Not used.');
            }

            public function assertAllowlistedMetadata(array $metadata): array
            {
                return $metadata;
            }
        };

        $explorer = new PgsqlSchemaExplorer($manager, $audit);

        expect($explorer->listSchemas('t1', 'p1', 'r1', 1))->toBe(['public']);

        $objects = $explorer->listObjects('t1', 'p1', 'r1', 1, 'public');
        expect($objects)->toBe([
            ['name' => 'active_orders', 'type' => 'view'],
            ['name' => 'orders', 'type' => 'table'],
        ]);

        $desc = $explorer->describeTable('t1', 'p1', 'r1', 1, 'public', 'orders');
        expect($desc['columns'])->toHaveCount(3)
            ->and($desc['columns'][0]['name'])->toBe('id')
            ->and($desc['columns'][0]['is_primary_key'])->toBeTrue()
            ->and($desc['indexes'])->not->toBeEmpty()
            ->and($desc['constraints'])->not->toBeEmpty();

        expect(fn () => $explorer->listObjects('t1', 'p1', 'r1', 1, 'pg_catalog'))
            ->toThrow(StudioExplorerException::class);
        expect(fn () => $explorer->describeTable('t1', 'p1', 'r1', 1, 'information_schema', 'tables'))
            ->toThrow(StudioExplorerException::class);

        expect($recorded)->toHaveCount(2)
            ->and($recorded[0]['outcome'])->toBe('denied')
            ->and($recorded[1]['outcome'])->toBe('denied');
    });
});
