<?php

declare(strict_types=1);

function runInRollback(callable $callback): void
{
    $pdo = controlPlanePdo();
    $pdo->beginTransaction();

    try {
        $callback($pdo);
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

it('contains all required control-plane tables', function (): void {
    $pdo = controlPlanePdo();
    $tables = $pdo->query(
        "SELECT tablename FROM pg_tables WHERE schemaname = 'public'"
    )->fetchAll(PDO::FETCH_COLUMN);

    $required = [
        'principals',
        'sessions',
        'principal_sessions',
        'tenants',
        'memberships',
        'projects',
        'founding50_allocations',
        'database_resources',
        'credential_refs',
        'idempotency_records',
        'operation_intents',
        'outcome_evidences',
        'audit_events',
        'jobs',
        'failed_jobs',
    ];

    foreach ($required as $table) {
        expect($tables)->toContain($table);
    }
});

it('prevents removing or demoting the last owner of a tenant', function (): void {
    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'one@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-2', 'two@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'Owner Tenant')");
        $pdo->exec("INSERT INTO memberships (tenant_id, principal_id, role) VALUES ('t-1', 'p-1', 'owner')");

        expect(fn () => $pdo->exec("DELETE FROM memberships WHERE tenant_id = 't-1' AND principal_id = 'p-1'"))
            ->toThrow(PDOException::class, 'Cannot remove or demote the last owner');
    });

    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'one@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'Owner Tenant')");
        $pdo->exec("INSERT INTO memberships (tenant_id, principal_id, role) VALUES ('t-1', 'p-1', 'owner')");

        expect(fn () => $pdo->exec("UPDATE memberships SET role = 'member' WHERE tenant_id = 't-1' AND principal_id = 'p-1'"))
            ->toThrow(PDOException::class, 'Cannot remove or demote the last owner');
    });

    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'one@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-2', 'two@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'organization', 'Team Tenant')");
        $pdo->exec("INSERT INTO memberships (tenant_id, principal_id, role) VALUES ('t-1', 'p-1', 'owner')");
        $pdo->exec("INSERT INTO memberships (tenant_id, principal_id, role) VALUES ('t-1', 'p-2', 'owner')");

        $affected = $pdo->exec("DELETE FROM memberships WHERE tenant_id = 't-1' AND principal_id = 'p-1'");
        expect($affected)->toBe(1);
    });
});

it('enforces Founding 50 slot bounds (1..50) and uniqueness per principal and slot', function (): void {
    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'f1@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'F1')");

        expect(fn () => $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-0', 'p-1', 't-1', 0, 'reserved', CURRENT_TIMESTAMP)"
        ))->toThrow(PDOException::class);
    });

    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'f1@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'F1')");

        expect(fn () => $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-51', 'p-1', 't-1', 51, 'reserved', CURRENT_TIMESTAMP)"
        ))->toThrow(PDOException::class);
    });

    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'f1@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-2', 'f2@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'F1')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-2', 'personal', 'F2')");
        $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-1', 'p-1', 't-1', 1, 'reserved', CURRENT_TIMESTAMP)"
        );

        expect(fn () => $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-dup-p', 'p-1', 't-2', 2, 'reserved', CURRENT_TIMESTAMP)"
        ))->toThrow(PDOException::class);
    });

    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'f1@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-2', 'f2@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'F1')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-2', 'personal', 'F2')");
        $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-1', 'p-1', 't-1', 1, 'reserved', CURRENT_TIMESTAMP)"
        );

        expect(fn () => $pdo->exec(
            "INSERT INTO founding50_allocations (id, principal_id, tenant_id, slot_number, status, consented_at) VALUES ('f-dup-s', 'p-2', 't-2', 1, 'reserved', CURRENT_TIMESTAMP)"
        ))->toThrow(PDOException::class);
    });
});

it('stores only references/versions in credential_refs with no plaintext password column', function (): void {
    $pdo = controlPlanePdo();
    $columns = $pdo->query(
        "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'credential_refs'"
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($columns as $column) {
        expect(strtolower((string) $column))->not->toContain('password');
        expect(strtolower((string) $column))->not->toContain('secret');
        expect(strtolower((string) $column))->not->toContain('plaintext');
    }

    expect($columns)->toContain('id', 'database_resource_id', 'generation', 'version', 'revoked_at', 'revocation_verified_at');
});

it('enforces a single external_activation outcome evidence per database resource generation', function (): void {
    runInRollback(function (PDO $pdo): void {
        $pdo->exec("INSERT INTO principals (id, email, password_hash) VALUES ('p-1', 'a@utomo.test', 'hash')");
        $pdo->exec("INSERT INTO tenants (id, kind, name) VALUES ('t-1', 'personal', 'A')");
        $pdo->exec("INSERT INTO projects (id, tenant_id, name) VALUES ('pr-1', 't-1', 'Default')");
        $pdo->exec("INSERT INTO database_resources (id, tenant_id, project_id, logical_name, db_name, role_name, generation, status) VALUES ('db-1', 't-1', 'pr-1', 'main', 'utomo_main_1', 'utomo_role_1', 1, 'ready')");
        $pdo->exec("INSERT INTO outcome_evidences (id, database_resource_id, generation, evidence_type, summary_json) VALUES ('ev-1', 'db-1', 1, 'external_activation', '{}'::jsonb)");

        expect(fn () => $pdo->exec(
            "INSERT INTO outcome_evidences (id, database_resource_id, generation, evidence_type, summary_json) VALUES ('ev-2', 'db-1', 1, 'external_activation', '{}'::jsonb)"
        ))->toThrow(PDOException::class);
    });
});
