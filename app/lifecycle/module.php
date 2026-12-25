<?php

declare(strict_types=1);

use App\Lifecycle\Contract\DatabaseLifecycleServiceInterface;
use App\Lifecycle\Service\DatabaseLifecycleService;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        DatabaseLifecycleServiceInterface::class => DatabaseLifecycleService::class,
    ],
    'arguments' => [
        DatabaseLifecycleService::class => [
            'studioAgentRole' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('studio.agent.username'),
        ],
    ],
];
