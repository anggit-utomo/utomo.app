<?php

declare(strict_types=1);

namespace App\Tenancy\Contract;

use App\Tenancy\Enum\MembershipRole;

interface TenantMembershipServiceInterface
{
    /**
     * @return array{invitation_id: string, raw_token: string, expires_at: string, role: string}
     */
    public function inviteMember(
        string $actorPrincipalId,
        string $tenantId,
        string $invitedEmail,
        MembershipRole $role,
        int $ttlHours = 72,
    ): array;

    public function revokeInvitation(
        string $actorPrincipalId,
        string $tenantId,
        string $invitationId,
    ): void;

    /**
     * @return array{tenant_id: string, principal_id: string, role: string}
     */
    public function acceptInvitation(
        string $rawToken,
        string $principalId,
    ): array;

    public function updateMemberRole(
        string $actorPrincipalId,
        string $tenantId,
        string $targetPrincipalId,
        MembershipRole $newRole,
    ): void;

    public function transferOwnership(
        string $actorPrincipalId,
        string $tenantId,
        string $newOwnerPrincipalId,
    ): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function listMembers(
        string $actorPrincipalId,
        string $tenantId,
    ): array;
}
