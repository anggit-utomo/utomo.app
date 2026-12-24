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
}
