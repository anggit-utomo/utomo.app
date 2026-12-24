<?php

declare(strict_types=1);

use App\Provisioning\Contract\ActivationObserverInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Service\CredentialLifecycleService;
use App\Provisioning\Service\HybridActivationObserver;
use App\Provisioning\Service\ProvisioningCoordinator;

return [
    'bindings' => [
        ProvisioningCoordinatorInterface::class => ProvisioningCoordinator::class,
        CredentialLifecycleServiceInterface::class => CredentialLifecycleService::class,
        ActivationObserverInterface::class => HybridActivationObserver::class,
    ],
];
