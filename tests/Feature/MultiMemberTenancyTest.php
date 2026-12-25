<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Billing\Service\Founding50Allocator;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Support\Uuid;
use App\Tenancy\Enum\MembershipRole;
use App\Tenancy\Exception\TenantAccessDeniedException;
use App\Tenancy\Service\TenantMembershipService;
use App\Tenancy\Service\TenantService;

it('manages invitations, RBAC, last-owner protection, and ownership transfer without moving Founding 50 or logging raw tokens', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $memberships = new TenantMembershipService($qb, $conn, $conn, $audit);
        $founding50 = new Founding50Allocator($qb, $conn, $tenancy, $audit);

        $owner = $signup->signup('owner@utomo.test', 'very-strong-pass-123', 'Acme Org');
        $invitee = $signup->signup('member@utomo.test', 'very-strong-pass-123', 'Member Personal');
        $other = $signup->signup('other@utomo.test', 'very-strong-pass-123', 'Other Personal');

        // Mark owner verified and claim Founding 50 slot on owner's tenant.
        $qb->create()
            ->table('principals')
            ->where('id', '=', $owner['principal_id'])
            ->update(['email_verified_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);
        $claim = $founding50->claim(
            Uuid::v4(),
            $owner['principal_id'],
            $owner['tenant_id'],
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
        );
        expect($claim['principal_id'])->toBe($owner['principal_id']);

        // Cannot invite directly as owner.
        expect(fn () => $memberships->inviteMember(
            $owner['principal_id'],
            $owner['tenant_id'],
            'admin@utomo.test',
            MembershipRole::Owner,
        ))->toThrow(TenantAccessDeniedException::class);

        // Invite member stores only SHA-256 hash.
        $invite = $memberships->inviteMember(
            $owner['principal_id'],
            $owner['tenant_id'],
            'member@utomo.test',
            MembershipRole::Member,
        );

        $stored = $qb->create()
            ->table('tenant_invitations')
            ->select('token_hash')
            ->where('id', '=', $invite['invitation_id'])
            ->first();
        expect((string) $stored['token_hash'])->toBe(hash('sha256', $invite['raw_token']));
        expect((string) $stored['token_hash'])->not->toBe($invite['raw_token']);

        // Wrong email principal cannot accept invitation.
        expect(fn () => $memberships->acceptInvitation($invite['raw_token'], $other['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Invitee accepts invitation.
        $accepted = $memberships->acceptInvitation($invite['raw_token'], $invitee['principal_id']);
        expect($accepted['tenant_id'])->toBe($owner['tenant_id']);
        expect($accepted['role'])->toBe(MembershipRole::Member->value);

        // Replay fails loudly.
        expect(fn () => $memberships->acceptInvitation($invite['raw_token'], $invitee['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Revoked invitation fails loudly.
        $revokedInvite = $memberships->inviteMember(
            $owner['principal_id'],
            $owner['tenant_id'],
            'other@utomo.test',
            MembershipRole::Member,
        );
        $memberships->revokeInvitation($owner['principal_id'], $owner['tenant_id'], $revokedInvite['invitation_id']);
        expect(fn () => $memberships->acceptInvitation($revokedInvite['raw_token'], $other['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Expired invitation fails loudly.
        $expiredInvite = $memberships->inviteMember(
            $owner['principal_id'],
            $owner['tenant_id'],
            'other@utomo.test',
            MembershipRole::Member,
        );
        $qb->create()
            ->table('tenant_invitations')
            ->where('id', '=', $expiredInvite['invitation_id'])
            ->update(['expires_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 hour')]);
        expect(fn () => $memberships->acceptInvitation($expiredInvite['raw_token'], $other['principal_id']))
            ->toThrow(TenantAccessDeniedException::class);

        // Member cannot invite an admin.
        expect(fn () => $memberships->inviteMember(
            $invitee['principal_id'],
            $owner['tenant_id'],
            'third@utomo.test',
            MembershipRole::Admin,
        ))->toThrow(TenantAccessDeniedException::class);

        // Cannot demote or remove the last owner.
        expect(fn () => $memberships->updateMemberRole(
            $owner['principal_id'],
            $owner['tenant_id'],
            $owner['principal_id'],
            MembershipRole::Admin,
        ))->toThrow(TenantAccessDeniedException::class);
        expect(fn () => $tenancy->removeMember(
            $owner['principal_id'],
            $owner['tenant_id'],
            $owner['principal_id'],
        ))->toThrow(TenantAccessDeniedException::class);

        // Controlled ownership transfer promotes invitee to owner and demotes old owner to admin.
        $memberships->transferOwnership($owner['principal_id'], $owner['tenant_id'], $invitee['principal_id']);
        $rows = $memberships->listMembers($invitee['principal_id'], $owner['tenant_id']);
        $rolesByPrincipal = [];
        foreach ($rows as $row) {
            $rolesByPrincipal[(string) $row['principal_id']] = (string) $row['role'];
        }
        expect($rolesByPrincipal[$invitee['principal_id']])->toBe('owner');
        expect($rolesByPrincipal[$owner['principal_id']])->toBe('admin');

        // Founding 50 allocation stays attached to the original principal (never transferred).
        $ownerAllocation = $founding50->findForPrincipal($owner['principal_id']);
        $inviteeAllocation = $founding50->findForPrincipal($invitee['principal_id']);
        expect($ownerAllocation)->not->toBeNull();
        expect($ownerAllocation['principal_id'])->toBe($owner['principal_id']);
        expect($inviteeAllocation)->toBeNull();

        // Audit trail contains redacted membership events and NEVER the raw invitation token.
        $events = $audit->listForTenant($owner['tenant_id'], $invitee['principal_id']);
        $actions = array_column($events, 'action');
        expect($actions)->toContain('tenant.invitation_created');
        expect($actions)->toContain('tenant.invitation_accepted');
        expect($actions)->toContain('tenant.invitation_revoked');
        expect($actions)->toContain('tenant.invitation_denied');
        expect($actions)->toContain('tenant.ownership_transferred');

        $serializedAudit = json_encode($events);
        expect($serializedAudit)->not->toContain($invite['raw_token']);
        expect($serializedAudit)->not->toContain($revokedInvite['raw_token']);
        expect($serializedAudit)->not->toContain($expiredInvite['raw_token']);
    });
});
