<?php

declare(strict_types=1);

use App\Audit\Contract\MembershipCheckerInterface;
use App\Tenancy\Contract\TenantMembershipServiceInterface;
use App\Tenancy\Contract\TenantServiceInterface;
use App\Tenancy\Service\TenantMembershipService;
use App\Tenancy\Service\TenantService;

return [
    'bindings' => [
        TenantServiceInterface::class => TenantService::class,
        MembershipCheckerInterface::class => TenantService::class,
        TenantMembershipServiceInterface::class => TenantMembershipService::class,
    ],
];
