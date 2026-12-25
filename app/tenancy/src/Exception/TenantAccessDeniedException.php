<?php

declare(strict_types=1);

namespace App\Tenancy\Exception;

use Marko\Core\Exceptions\MarkoException;

class TenantAccessDeniedException extends MarkoException
{
    public static function notMember(string $principalId, string $tenantId): self
    {
        return new self(
            message: 'Access to the requested tenant is denied.',
            context: sprintf('Principal %s is not a member of tenant %s.', $principalId, $tenantId),
            suggestion: 'Switch to a tenant the principal belongs to or request an authorized membership.',
        );
    }

    public static function ownerRequired(string $principalId, string $tenantId): self
    {
        return new self(
            message: 'Owner role is required to perform this action.',
            context: sprintf('Principal %s does not hold the owner role in tenant %s.', $principalId, $tenantId),
            suggestion: 'Ask a tenant owner to perform this membership change.',
        );
    }

    public static function lastOwnerProtected(string $tenantId): self
    {
        return new self(
            message: 'Cannot remove or demote the last owner of a tenant.',
            context: sprintf('Tenant %s must always retain at least one owner membership.', $tenantId),
            suggestion: 'Assign another principal as owner before removing this owner.',
        );
    }

    public static function invalidInvitation(string $reason): self
    {
        return new self(
            message: 'Invitation token is invalid or no longer usable.',
            context: $reason,
            suggestion: 'Request a fresh organization invitation from an owner or admin.',
        );
    }

    public static function invalidRoleTransition(string $reason): self
    {
        return new self(
            message: 'Requested role change is not allowed.',
            context: $reason,
            suggestion: 'Use transferOwnership() to move ownership to an existing member.',
        );
    }
}
