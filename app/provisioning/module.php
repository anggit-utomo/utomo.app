<?php

declare(strict_types=1);

use App\Provisioning\Contract\ActivationObserverInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Service\CredentialLifecycleService;
use App\Provisioning\Service\HybridActivationObserver;
use App\Provisioning\Service\ProvisioningCoordinator;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        ProvisioningDriverInterface::class => SharedClusterPgsqlDriver::class,
        ProvisioningCoordinatorInterface::class => ProvisioningCoordinator::class,
        CredentialLifecycleServiceInterface::class => CredentialLifecycleService::class,
        ActivationObserverInterface::class => HybridActivationObserver::class,
    ],
    'arguments' => [
        SharedClusterPgsqlDriver::class => [
            'adminDatabase' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('tenant_database.database'),
            'adminUsername' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('tenant_database.username'),
            'adminPassword' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('tenant_database.password'),
            'connectionFactory' => function (ContainerInterface $container): Closure {
                $config = $container->get(ConfigRepositoryInterface::class);
                $host = (string) $config->get('tenant_database.host');
                $port = (int) $config->get('tenant_database.port');

                return static function (string $database, string $username, string $password) use ($host, $port): PDO {
                    return new PDO(
                        sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database),
                        $username,
                        $password,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                    );
                };
            },
        ],
    ],
];
