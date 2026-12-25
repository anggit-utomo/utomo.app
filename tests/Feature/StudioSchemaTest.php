<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\StudioSchema\Exception\StudioSchemaException;
use App\StudioSchema\Service\PgsqlSchemaManager;
use Marko\Core\Application;

it('previews FK and view dependencies, defaults to RESTRICT, and blocks unconfirmed CASCADE', function (): void {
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
    $dbName = 'utomo_sch_db_' . $suffix;
    $roleName = 'utomo_sch_role_' . $suffix;
    $pass = bin2hex(random_bytes(16));

    try {
        $driver->provision($dbName, $roleName, $pass);
        $pdo = $adminFactory($dbName, $roleName, $pass);
        $pdo->exec('CREATE TABLE parents (id SERIAL PRIMARY KEY, name TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE children (id SERIAL PRIMARY KEY, parent_id INT NOT NULL REFERENCES parents(id))');
        $pdo->exec('CREATE VIEW parent_names AS SELECT name FROM parents');
        $pdo->exec('CREATE TABLE standalone (id SERIAL PRIMARY KEY)');

        $manager = new class($pdo) implements StudioConnectionManagerInterface {
            public function __construct(private readonly PDO $pdo) {}

            public function withTenantConnection(string $t, string $p, string $r, int $g, callable $cb): mixed
            {
                return $cb($this->pdo, ['id' => $r, 'tenant_id' => $t, 'logical_name' => 's', 'db_name' => 'd', 'role_name' => 'u', 'generation' => $g]);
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
                throw \Marko\Core\Exceptions\UnsupportedFeatureException::forDriver('listForTenant', 'studio-schema-test', 'Not used in this test.');
            }

            public function assertAllowlistedMetadata(array $metadata): array
            {
                return $metadata;
            }
        };

        $schemaMgr = new PgsqlSchemaManager($manager, $audit);

        $preview = $schemaMgr->previewDropTable('t1', 'p1', 'r1', 1, 'public', 'parents');
        expect($preview['has_dependencies'])->toBeTrue()
            ->and($preview['mode_default'])->toBe('restrict')
            ->and($preview['safe_to_drop_restrict'])->toBeFalse()
            ->and($preview['referencing_foreign_keys'])->toHaveCount(1)
            ->and($preview['referencing_views'])->toHaveCount(1);

        expect(fn () => $schemaMgr->dropTable('t1', 'p1', 'r1', 1, 'public', 'parents'))
            ->toThrow(StudioSchemaException::class);

        expect(fn () => $schemaMgr->dropTable('t1', 'p1', 'r1', 1, 'public', 'parents', cascade: true, confirmedCascade: false))
            ->toThrow(StudioSchemaException::class);

        $dropped = $schemaMgr->dropTable('t1', 'p1', 'r1', 1, 'public', 'standalone');
        expect($dropped['dropped'])->toBeTrue()
            ->and($dropped['mode'])->toBe('restrict')
            ->and($recorded)->toHaveCount(2)
            ->and($recorded[0]['outcome'])->toBe('failed')
            ->and($recorded[1]['outcome'])->toBe('succeeded')
            ->and($recorded[1]['action'])->toBe('studio.schema.drop_table');
    } finally {
        try {
            $driver->deprovision($dbName, $roleName);
        } catch (Throwable) {
        }
    }
});
