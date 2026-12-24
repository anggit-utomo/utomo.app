<?php

declare(strict_types=1);

namespace App\Audit\Contract;

interface MembershipCheckerInterface
{
    public function assertMembership(string $principalId, string $tenantId): void;
}
