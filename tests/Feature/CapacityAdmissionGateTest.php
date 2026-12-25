<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Billing\Service\Founding50Allocator;
use App\Capacity\Exception\AdmissionDeniedException;
use App\Capacity\Service\NodeCapacityAdmissionGate;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Provisioning\Support\Uuid;
use App\Tenancy\Service\TenantService;

it('fails closed when admission_paused is true or headroom is unknown or exhausted', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);

        // Paused gate (DL-912)
        $pausedGate = new NodeCapacityAdmissionGate(
            queryBuilder: $qb,
            admissionPaused: true,
            usableRamMb: 8192,
            baseOsRamMb: 1024,
            workerRamMb: 1024,
            mgmtRamMb: 512,
            headroomReserveMb: 1024,
            perDbRamMb: 128,
            defaultNodeId: 'node-1',
        );
        expect($pausedGate->snapshot('node-1')['admissible'])->toBeFalse();
        expect($pausedGate->snapshot('node-1')['reason'])->toBe('admission_paused');
        expect(fn () => $pausedGate->assertAdmissible('node-1'))->toThrow(AdmissionDeniedException::class);

        // Unknown headroom (usable <= 0)
        $unknownGate = new NodeCapacityAdmissionGate(
            queryBuilder: $qb,
            admissionPaused: false,
            usableRamMb: 0,
            baseOsRamMb: 1024,
            workerRamMb: 1024,
            mgmtRamMb: 512,
            headroomReserveMb: 1024,
            perDbRamMb: 128,
            defaultNodeId: 'node-1',
        );
        expect($unknownGate->snapshot('node-1')['reason'])->toBe('headroom_unknown');
        expect(fn () => $unknownGate->assertAdmissible('node-1'))->toThrow(AdmissionDeniedException::class);

        // Exhausted headroom: B+W+M+H = 3584, perDb = 128 -> projected > 3600
        $exhaustedGate = new NodeCapacityAdmissionGate(
            queryBuilder: $qb,
            admissionPaused: false,
            usableRamMb: 3600,
            baseOsRamMb: 1024,
            workerRamMb: 1024,
            mgmtRamMb: 512,
            headroomReserveMb: 1024,
            perDbRamMb: 128,
            defaultNodeId: 'node-1',
        );
        expect($exhaustedGate->snapshot('node-1')['reason'])->toBe('headroom_exhausted');
        expect(fn () => $exhaustedGate->assertAdmissible('node-1'))->toThrow(AdmissionDeniedException::class);

        // Healthy headroom
        $healthyGate = new NodeCapacityAdmissionGate(
            queryBuilder: $qb,
            admissionPaused: false,
            usableRamMb: 8192,
            baseOsRamMb: 1024,
            workerRamMb: 1024,
            mgmtRamMb: 512,
            headroomReserveMb: 1024,
            perDbRamMb: 128,
            defaultNodeId: 'node-1',
        );
        expect($healthyGate->snapshot('node-1')['admissible'])->toBeTrue();
        $healthyGate->assertAdmissible('node-1');
    });
});

it('blocks provisioning even for Founding 50 principals when the Admission Gate is paused', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $founding50 = new Founding50Allocator($qb, $conn, $tenancy, $audit);

        $user = $signup->signup('cap-f50@utomo.test', 'very-strong-pass-123', 'Cap F50 Tenant');
        $qb->create()
            ->table('principals')
            ->where('id', '=', $user['principal_id'])
            ->update(['email_verified_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);
        $founding50->claim(
            Uuid::v4(),
            $user['principal_id'],
            $user['tenant_id'],
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );

        $pausedGate = new NodeCapacityAdmissionGate(
            queryBuilder: $qb,
            admissionPaused: true,
            usableRamMb: 8192,
            baseOsRamMb: 1024,
            workerRamMb: 1024,
            mgmtRamMb: 512,
            headroomReserveMb: 1024,
            perDbRamMb: 128,
            defaultNodeId: 'node-1',
        );

        $driver = new SharedClusterPgsqlDriver(
            adminDatabase: 'postgres',
            adminUsername: 'utomo_tenant_admin',
            adminPassword: 'utomo_tenant_local_password',
            connectionFactory: static fn (): PDO => $pdo,
        );

        $coordinator = new ProvisioningCoordinator(
            queryBuilder: $qb,
            transactions: $conn,
            membershipChecker: $tenancy,
            auditLogger: $audit,
            driver: $driver,
            admissionGate: $pausedGate,
        );

        expect(fn () => $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'blocked-db',
            'idem-cap-blocked',
        ))->toThrow(AdmissionDeniedException::class);
    });
});
