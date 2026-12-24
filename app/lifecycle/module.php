<?php

declare(strict_types=1);

use App\Lifecycle\Contract\DatabaseLifecycleServiceInterface;
use App\Lifecycle\Service\DatabaseLifecycleService;

return [
    'bindings' => [
        DatabaseLifecycleServiceInterface::class => DatabaseLifecycleService::class,
    ],
];
