<?php

declare(strict_types=1);

namespace App\Tenancy\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Support\Uuid;
use App\Tenancy\Contract\TenantMembershipServiceInterface;
use App\Tenancy\Enum\MembershipRole;
use App\Tenancy\Exception\TenantAccessDeniedException;
use DateTimeImmutable;
use DateTimeZone;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Throwable;

class TenantMembershipService implements TenantMembershipServiceInterface
{
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly ConnectionInterface $connection,
        private readonly TransactionInterface $transactions,
        private readonly AuditLoggerInterface $audit,
    ) {}

    /**
     * @return array{invitation_id: string, raw_token: string, expires_at: string, role: string}
     */
    public function inviteMember(
        string $actorPrincipalId,
        string $tenantId,
        string $invitedEmail,
        MembershipRole $role,
        int $ttlHours = 72,
    ): array {
        if ($role === MembershipRole::Owner) {
            throw TenantAccessDeniedException::invalidRoleTransition(
                'Cannot invite a principal directly as owner.',
            );
        }

        if ($ttlHours < 1 || $ttlHours > 720) {
            throw TenantAccessDeniedException::invalidInvitation('Invitation TTL must be between 1 and 720 hours.');
        }

        $normalizedEmail = strtolower(trim($invitedEmail));
        if ($normalizedEmail === '' || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw TenantAccessDeniedException::invalidInvitation('A valid invited email address is required.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $invitationId = Uuid::v4();
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify(sprintf('+%d hours', $ttlHours));

        $deniedReason = $this->transactions->transaction(function () use (
            $actorPrincipalId,
            $tenantId,
            $normalizedEmail,
            $role,
            $invitationId,
            $tokenHash,
            $expiresAt,
        ): ?string {
            $actorRole = $this->lockAndGetRole($actorPrincipalId, $tenantId);
            if ($role === MembershipRole::Admin && $actorRole !== MembershipRole::Owner) {
                return 'owner_required';
            }
            if (!in_array($actorRole, [MembershipRole::Owner, MembershipRole::Admin], true)) {
                return 'insufficient_role';
            }

            $this->queryBuilder->create()
                ->table('tenant_invitations')
                ->insert([
                    'id' => $invitationId,
                    'tenant_id' => $tenantId,
                    'invited_email' => $normalizedEmail,
                    'role' => $role,
                    'token_hash' => $tokenHash,
                    'invited_by' => $actorPrincipalId,
                    'expires_at' => $expiresAt,
                ]);

            return null;
        });

        if ($deniedReason !== null) {
            $this->recordDenied($tenantId, $actorPrincipalId, 'tenant.invitation_denied', 'tenant_invitation', null, $deniedReason);

            throw TenantAccessDeniedException::ownerRequired($actorPrincipalId, $tenantId);
        }

        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $actorPrincipalId,
            action: 'tenant.invitation_created',
            targetType: 'tenant_invitation',
            targetId: $invitationId,
            targetGeneration: null,
            outcome: 'succeeded',
            metadata: [
                'role' => $role->value,
            ],
        );

        return [
            'invitation_id' => $invitationId,
            'raw_token' => $rawToken,
            'expires_at' => $expiresAt->format(DATE_ATOM),
            'role' => $role->value,
        ];
    }

    public function revokeInvitation(
        string $actorPrincipalId,
        string $tenantId,
        string $invitationId,
    ): void {
        $deniedReason = $this->transactions->transaction(function () use ($actorPrincipalId, $tenantId, $invitationId): ?string {
            $actorRole = $this->lockAndGetRole($actorPrincipalId, $tenantId);
            if (!in_array($actorRole, [MembershipRole::Owner, MembershipRole::Admin], true)) {
                return 'insufficient_role';
            }

            $updated = $this->queryBuilder->create()
                ->table('tenant_invitations')
                ->where('id', '=', $invitationId)
                ->where('tenant_id', '=', $tenantId)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
                ]);

            if ($updated === 0) {
                throw TenantAccessDeniedException::invalidInvitation(
                    'Invitation does not exist, belongs to another tenant, or is already finalized.',
                );
            }

            return null;
        });

        if ($deniedReason !== null) {
            $this->recordDenied($tenantId, $actorPrincipalId, 'tenant.invitation_revoke_denied', 'tenant_invitation', $invitationId, $deniedReason);

            throw TenantAccessDeniedException::ownerRequired($actorPrincipalId, $tenantId);
        }

        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $actorPrincipalId,
            action: 'tenant.invitation_revoked',
            targetType: 'tenant_invitation',
            targetId: $invitationId,
            targetGeneration: null,
            outcome: 'succeeded',
        );
    }

    /**
     * @return array{tenant_id: string, principal_id: string, role: string}
     */
    public function acceptInvitation(
        string $rawToken,
        string $principalId,
    ): array {
        if ($rawToken === '') {
            throw TenantAccessDeniedException::invalidInvitation('Invitation token is required.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        /** @var array{tenant_id: string, invitation_id: string, role: string} $accepted */
        $accepted = $this->transactions->transaction(function () use ($tokenHash, $principalId, $now): array {
            $invitation = $this->queryBuilder->create()
                ->table('tenant_invitations')
                ->select('id', 'tenant_id', 'invited_email', 'role', 'expires_at', 'accepted_at', 'revoked_at')
                ->where('token_hash', '=', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($invitation === null) {
                throw TenantAccessDeniedException::invalidInvitation('Invitation token was not found.');
            }

            if ($invitation['revoked_at'] !== null) {
                throw TenantAccessDeniedException::invalidInvitation('Invitation has been revoked.');
            }

            if ($invitation['accepted_at'] !== null) {
                throw TenantAccessDeniedException::invalidInvitation('Invitation has already been accepted.');
            }

            $expiresAt = new DateTimeImmutable((string) $invitation['expires_at']);
            if ($expiresAt <= $now) {
                throw TenantAccessDeniedException::invalidInvitation('Invitation has expired.');
            }

            $principal = $this->queryBuilder->create()
                ->table('principals')
                ->select('email')
                ->where('id', '=', $principalId)
                ->first();

            if ($principal === null) {
                throw TenantAccessDeniedException::invalidInvitation('Accepting principal was not found.');
            }

            if (strtolower((string) $principal['email']) !== strtolower((string) $invitation['invited_email'])) {
                throw TenantAccessDeniedException::invalidInvitation(
                    'Authenticated principal email does not match the invited email address.',
                );
            }

            $tenantId = (string) $invitation['tenant_id'];
            $role = (string) $invitation['role'];

            $existingMember = $this->queryBuilder->create()
                ->table('memberships')
                ->select('role')
                ->where('tenant_id', '=', $tenantId)
                ->where('principal_id', '=', $principalId)
                ->first();

            if ($existingMember === null) {
                $this->connection->execute(
                    'INSERT INTO "memberships" ("tenant_id", "principal_id", "role") VALUES (:tenant_id, :principal_id, :role)',
                    [
                        'tenant_id' => $tenantId,
                        'principal_id' => $principalId,
                        'role' => $role,
                    ],
                );
            }

            $this->queryBuilder->create()
                ->table('tenant_invitations')
                ->where('id', '=', (string) $invitation['id'])
                ->update([
                    'accepted_at' => $now,
                    'accepted_by' => $principalId,
                ]);

            return [
                'tenant_id' => $tenantId,
                'invitation_id' => (string) $invitation['id'],
                'role' => $existingMember !== null ? (string) $existingMember['role'] : $role,
            ];
        });

        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $accepted['tenant_id'],
            principalId: $principalId,
            action: 'tenant.invitation_accepted',
            targetType: 'tenant_invitation',
            targetId: $accepted['invitation_id'],
            targetGeneration: null,
            outcome: 'succeeded',
            metadata: ['role' => $accepted['role']],
        );

        return [
            'tenant_id' => $accepted['tenant_id'],
            'principal_id' => $principalId,
            'role' => $accepted['role'],
        ];
    }

    public function updateMemberRole(
        string $actorPrincipalId,
        string $tenantId,
        string $targetPrincipalId,
        MembershipRole $newRole,
    ): void {
        if ($newRole === MembershipRole::Owner) {
            throw TenantAccessDeniedException::invalidRoleTransition(
                'Direct promotion to owner is disallowed; use transferOwnership().',
            );
        }

        try {
            $deniedReason = $this->transactions->transaction(function () use (
                $actorPrincipalId,
                $tenantId,
                $targetPrincipalId,
                $newRole,
            ): ?string {
                $actorRole = $this->lockAndGetRole($actorPrincipalId, $tenantId);
                if ($actorRole !== MembershipRole::Owner) {
                    return 'owner_required';
                }

                $updated = $this->queryBuilder->create()
                    ->table('memberships')
                    ->where('tenant_id', '=', $tenantId)
                    ->where('principal_id', '=', $targetPrincipalId)
                    ->update(['role' => $newRole]);

                if ($updated === 0) {
                    throw TenantAccessDeniedException::notMember($targetPrincipalId, $tenantId);
                }

                return null;
            });
        } catch (Throwable $exception) {
            if (str_contains($exception->getMessage(), 'Cannot remove or demote the last owner')) {
                throw TenantAccessDeniedException::lastOwnerProtected($tenantId);
            }

            throw $exception;
        }

        if ($deniedReason !== null) {
            $this->recordDenied($tenantId, $actorPrincipalId, 'tenant.member_role_update_denied', 'membership', $targetPrincipalId, $deniedReason);

            throw TenantAccessDeniedException::ownerRequired($actorPrincipalId, $tenantId);
        }

        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $actorPrincipalId,
            action: 'tenant.member_role_updated',
            targetType: 'membership',
            targetId: $targetPrincipalId,
            targetGeneration: null,
            outcome: 'succeeded',
            metadata: ['role' => $newRole->value],
        );
    }

    public function transferOwnership(
        string $actorPrincipalId,
        string $tenantId,
        string $newOwnerPrincipalId,
    ): void {
        if ($actorPrincipalId === $newOwnerPrincipalId) {
            throw TenantAccessDeniedException::invalidRoleTransition('Cannot transfer ownership to yourself.');
        }

        $deniedReason = $this->transactions->transaction(function () use (
            $actorPrincipalId,
            $tenantId,
            $newOwnerPrincipalId,
        ): ?string {
            $actorRole = $this->lockAndGetRole($actorPrincipalId, $tenantId);
            if ($actorRole !== MembershipRole::Owner) {
                return 'owner_required';
            }

            $target = $this->queryBuilder->create()
                ->table('memberships')
                ->select('role')
                ->where('tenant_id', '=', $tenantId)
                ->where('principal_id', '=', $newOwnerPrincipalId)
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw TenantAccessDeniedException::notMember($newOwnerPrincipalId, $tenantId);
            }

            // Promote target first so the last-owner trigger always sees an owner present.
            $this->queryBuilder->create()
                ->table('memberships')
                ->where('tenant_id', '=', $tenantId)
                ->where('principal_id', '=', $newOwnerPrincipalId)
                ->update(['role' => MembershipRole::Owner]);

            $this->queryBuilder->create()
                ->table('memberships')
                ->where('tenant_id', '=', $tenantId)
                ->where('principal_id', '=', $actorPrincipalId)
                ->update(['role' => MembershipRole::Admin]);

            return null;
        });

        if ($deniedReason !== null) {
            $this->recordDenied($tenantId, $actorPrincipalId, 'tenant.ownership_transfer_denied', 'tenant', $tenantId, $deniedReason);

            throw TenantAccessDeniedException::ownerRequired($actorPrincipalId, $tenantId);
        }

        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $actorPrincipalId,
            action: 'tenant.ownership_transferred',
            targetType: 'tenant',
            targetId: $tenantId,
            targetGeneration: null,
            outcome: 'succeeded',
            metadata: [
                'role' => MembershipRole::Owner->value,
                'reason_code' => 'ownership_transferred_payer_unchanged',
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMembers(
        string $actorPrincipalId,
        string $tenantId,
    ): array {
        $this->lockAndGetRole($actorPrincipalId, $tenantId);

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->queryBuilder->create()
            ->table('memberships')
            ->select('memberships.principal_id', 'memberships.role', 'memberships.created_at', 'principals.email')
            ->join('principals', 'principals.id', '=', 'memberships.principal_id')
            ->where('memberships.tenant_id', '=', $tenantId)
            ->orderBy('memberships.created_at')
            ->get();

        return $rows;
    }

    private function lockAndGetRole(string $principalId, string $tenantId): MembershipRole
    {
        $row = $this->queryBuilder->create()
            ->table('memberships')
            ->select('role')
            ->where('tenant_id', '=', $tenantId)
            ->where('principal_id', '=', $principalId)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            throw TenantAccessDeniedException::notMember($principalId, $tenantId);
        }

        return MembershipRole::from((string) $row['role']);
    }

    private function recordDenied(
        string $tenantId,
        string $principalId,
        string $action,
        string $targetType,
        ?string $targetId,
        string $reasonCode,
    ): void {
        $this->audit->record(
            id: Uuid::v4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: $targetType,
            targetId: $targetId,
            targetGeneration: null,
            outcome: 'denied',
            metadata: ['reason_code' => $reasonCode],
        );
    }
}
