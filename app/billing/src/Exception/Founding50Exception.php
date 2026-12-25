<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use Marko\Core\Exceptions\MarkoException;

class Founding50Exception extends MarkoException
{
    public static function emailNotVerified(string $principalId): self
    {
        return new self(
            message: 'Email verification is required before claiming a Founding 20 slot.',
            context: sprintf('Principal %s does not have a verified email address.', $principalId),
            suggestion: 'Verify the principal email address before retrying the claim.',
        );
    }

    public static function alreadyClaimed(string $principalId): self
    {
        return new self(
            message: 'Principal has already claimed a Founding 20 slot.',
            context: sprintf('Founding 20 is strictly limited to one slot per verified principal (%s).', $principalId),
            suggestion: 'Use the existing Founding 20 allocation rather than claiming another slot.',
        );
    }

    public static function slotsExhausted(): self
    {
        return new self(
            message: 'All 20 Founding 20 slots have been claimed.',
            context: 'The Founding 20 program is hard-capped at 20 verified principals (ADR 0010).',
            suggestion: 'Enroll the principal in standard onboarding or a waitlist.',
        );
    }

    public static function allocationNotFound(string $principalId): self
    {
        return new self(
            message: 'No Founding 20 allocation was found for this principal.',
            context: sprintf('Principal %s does not hold a Founding 20 allocation.', $principalId),
            suggestion: 'Claim a Founding 20 slot before attempting to activate or inspect benefits.',
        );
    }

    public static function alreadyStarted(string $principalId): self
    {
        return new self(
            message: 'Founding 20 benefit window has already started.',
            context: sprintf('Principal %s cannot restart the 6-month Founding 20 benefit window.', $principalId),
            suggestion: 'Inspect the existing benefit_started_at and benefit_expires_at timestamps.',
        );
    }

    public static function noVerifiedUsableDatabase(string $tenantId, string $databaseResourceId, int $generation): self
    {
        return new self(
            message: 'Founding 20 benefit requires a verified usable database resource.',
            context: sprintf(
                'No ready database resource %s (generation %d) with provision_verified evidence exists for tenant %s.',
                $databaseResourceId,
                $generation,
                $tenantId,
            ),
            suggestion: 'Complete database provisioning and record provision_verified evidence first.',
        );
    }

    public static function tenantMismatch(string $principalId, string $allocationTenantId, string $requestedTenantId): self
    {
        return new self(
            message: 'Database resource tenant does not match the Founding 20 allocation tenant.',
            context: sprintf(
                'Principal %s holds a Founding 20 allocation for tenant %s, not tenant %s.',
                $principalId,
                $allocationTenantId,
                $requestedTenantId,
            ),
            suggestion: 'Verify a usable database resource inside the same tenant as the Founding 20 allocation.',
        );
    }
}
