<?php

declare(strict_types=1);

use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Service\ProvisioningCoordinator;

return [
    'bindings' => [
        ProvisioningCoordinatorInterface::class => ProvisioningCoordinator::class,
    ],
];
