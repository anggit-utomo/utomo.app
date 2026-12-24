<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Billing\Enum\AllocationStatus;
use App\Billing\Exception\Founding50Exception;
use App\Billing\Service\Founding50Allocator;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Tenancy\Exception\TenantAccessDeniedException;
use App\Tenancy\Service\TenantService;

function billingUuidV4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

it('requires email verification and tenant membership before claiming a Founding 50 slot', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $allocator = new Founding50Allocator($conn, $conn, $tenancy, $audit);

        $userA = $signup->signup('unverified@utomo.test', 'very-strong-pass-123', 'User A');
        $userB = $signup->signup('other@utomo.test', 'very-strong-pass-456', 'User B');

        // Unverified principal is rejected
        expect(fn () => $allocator->claim(billingUuidV4(), $userA['principal_id'], $userA['tenant_id'], new DateTimeImmutable()))
            ->toThrow(Founding50Exception::class, 'Email verification is required');

        // Verify email, then confirm claiming for a tenant they don't belong to is rejected
        $auth->markEmailVerified($userA['principal_id'], new DateTimeImmutable());
        expect(fn () => $allocator->claim(billingUuidV4(), $userA['principal_id'], $userB['tenant_id'], new DateTimeImmutable()))
            ->toThrow(TenantAccessDeniedException::class);
    });
});

it('claims slot 1 as reserved with null benefit dates and rejects duplicate claims across new tenants', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $allocator = new Founding50Allocator($conn, $conn, $tenancy, $audit);

        $user = $signup->signup('founder1@utomo.test', 'very-strong-pass-123', 'Founder Personal');
        $auth->markEmailVerified($user['principal_id'], new DateTimeImmutable());

        $claim = $allocator->claim(billingUuidV4(), $user['principal_id'], $user['tenant_id'], new DateTimeImmutable());

        expect($claim['slot_number'])->toBe(1);
        expect($claim['status'])->toBe(AllocationStatus::Reserved->value);
        expect($claim['benefit_started_at'])->toBeNull();
        expect($claim['benefit_expires_at'])->toBeNull();

        // Create a second tenant owned by the same principal and attempt duplicate claim
        $secondTenant = $tenancy->createPersonalTenantWithDefaultProject(
            billingUuidV4(),
            billingUuidV4(),
            $user['principal_id'],
            'Second Org',
        );

        expect(fn () => $allocator->claim(billingUuidV4(), $user['principal_id'], $secondTenant['tenant_id'], new DateTimeImmutable()))
            ->toThrow(Founding50Exception::class, 'already claimed');

        // Verify redacted audit event logged
        $events = $audit->listForTenant($user['tenant_id'], $user['principal_id']);
        $actions = array_column($events, 'action');
        expect($actions)->toContain('founding50.claimed');
    });
});

it('rejects claim #51 cleanly after 50 verified principals claim slots', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $allocator = new Founding50Allocator($conn, $conn, $tenancy, $audit);

        for ($i = 1; $i <= 50; $i++) {
            $user = $signup->signup("founder{$i}@utomo.test", 'very-strong-pass-123', "Founder {$i}");
            $auth->markEmailVerified($user['principal_id'], new DateTimeImmutable());
            $claim = $allocator->claim(billingUuidV4(), $user['principal_id'], $user['tenant_id'], new DateTimeImmutable());
            expect($claim['slot_number'])->toBe($i);
        }

        $user51 = $signup->signup('founder51@utomo.test', 'very-strong-pass-123', 'Founder 51');
        $auth->markEmailVerified($user51['principal_id'], new DateTimeImmutable());

        expect(fn () => $allocator->claim(billingUuidV4(), $user51['principal_id'], $user51['tenant_id'], new DateTimeImmutable()))
            ->toThrow(Founding50Exception::class, 'All 50 Founding 50 slots');
    });
});

it('starts the 6-month benefit only on the first verified usable database resource and expires to expired_grace without charges', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $allocator = new Founding50Allocator($conn, $conn, $tenancy, $audit);

        $user = $signup->signup('benefit@utomo.test', 'very-strong-pass-123', 'Benefit Tenant');
        $auth->markEmailVerified($user['principal_id'], new DateTimeImmutable());
        $claim = $allocator->claim(billingUuidV4(), $user['principal_id'], $user['tenant_id'], new DateTimeImmutable());

        $resourceId = billingUuidV4();

        // Provisioning database without provision_verified evidence cannot start benefit
        $conn->execute(
            'INSERT INTO "database_resources" ("id", "tenant_id", "project_id", "logical_name", "db_name", "role_name", "generation", "status") '
            . 'VALUES (:id, :tenant_id, :project_id, :logical_name, :db_name, :role_name, 1, :status)',
            [
                'id' => $resourceId,
                'tenant_id' => $user['tenant_id'],
                'project_id' => $user['project_id'],
                'logical_name' => 'app-db',
                'db_name' => 'utomo_db_1',
                'role_name' => 'utomo_role_1',
                'status' => 'provisioning',
            ],
        );

        expect(fn () => $allocator->startBenefitOnFirstVerifiedDatabase($user['principal_id'], $user['tenant_id'], $resourceId, 1))
            ->toThrow(Founding50Exception::class, 'verified usable database resource');

        // Mark database ready + record provision_verified outcome evidence
        $conn->execute('UPDATE "database_resources" SET "status" = :status WHERE "id" = :id', ['status' => 'ready', 'id' => $resourceId]);
        $conn->execute(
            'INSERT INTO "outcome_evidences" ("id", "operation_intent_id", "database_resource_id", "generation", "evidence_type", "summary_json") '
            . 'VALUES (:id, NULL, :resource_id, 1, :evidence_type, :summary_json)',
            [
                'id' => billingUuidV4(),
                'resource_id' => $resourceId,
                'evidence_type' => 'provision_verified',
                'summary_json' => '{}',
            ],
        );

        $started = $allocator->startBenefitOnFirstVerifiedDatabase($user['principal_id'], $user['tenant_id'], $resourceId, 1);
        expect($started['status'])->toBe(AllocationStatus::Active->value);
        expect($started['benefit_started_at'])->not->toBeNull();
        expect($started['benefit_expires_at'])->not->toBeNull();

        // Cannot restart an already started benefit
        expect(fn () => $allocator->startBenefitOnFirstVerifiedDatabase($user['principal_id'], $user['tenant_id'], $resourceId, 1))
            ->toThrow(Founding50Exception::class, 'already started');

        // Fast-forward expiry and verify transition to expired_grace
        $conn->execute(
            'UPDATE "founding50_allocations" SET "benefit_expires_at" = CURRENT_TIMESTAMP - INTERVAL \'1 day\' WHERE "id" = :id',
            ['id' => $claim['id']],
        );

        $expiredCount = $allocator->expireDueBenefits();
        expect($expiredCount)->toBe(1);

        $after = $allocator->findForPrincipal($user['principal_id']);
        expect($after)->not->toBeNull();
        expect((string) $after['status'])->toBe(AllocationStatus::ExpiredGrace->value);

        $events = $audit->listForTenant($user['tenant_id'], $user['principal_id']);
        $actions = array_column($events, 'action');
        expect($actions)->toContain('founding50.benefit_started');
        expect($actions)->toContain('founding50.expired_grace');
    });
});
