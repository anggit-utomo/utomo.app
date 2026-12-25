<?php

declare(strict_types=1);

namespace App\Provisioning\Contract;

use App\Provisioning\ValueObject\StudioLimits;

interface StudioLimitsResolverInterface
{
    public function resolveForTenant(string $tenantId): StudioLimits;
}
