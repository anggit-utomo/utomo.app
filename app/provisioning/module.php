<?php

declare(strict_types=1);

use App\Capacity\Contract\AdmissionGateInterface;
use App\Provisioning\Contract\ActivationObserverInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Contract\StudioAgentAccessInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Service\CredentialLifecycleService;
use App\Provisioning\Service\HybridActivationObserver;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Provisioning\Service\StudioConnectionManager;
use App\Provisioning\Service\StudioLimitsResolver;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        ProvisioningDriverInterface::class => SharedClusterPgsqlDriver::class,
        StudioAgentAccessInterface::class => SharedClusterPgsqlDriver::class,
        ProvisioningCoordinatorInterface::class => ProvisioningCoordinator::class,
        CredentialLifecycleServiceInterface::class => CredentialLifecycleService::class,
        ActivationObserverInterface::class => HybridActivationObserver::class,
        StudioLimitsResolverInterface::class => StudioLimitsResolver::class,
        StudioConnectionManagerInterface::class => StudioConnectionManager::class,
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
        ProvisioningCoordinator::class => [
            'studioAgentRole' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('studio.agent.username'),
            'admissionGate' => fn (ContainerInterface $container): AdmissionGateInterface => $container->get(AdmissionGateInterface::class),
        ],
        StudioLimitsResolver::class => [
            'freeLimits' => fn (ContainerInterface $container): array => (array) $container->get(ConfigRepositoryInterface::class)->get('studio.limits.free'),
            'founding50Limits' => fn (ContainerInterface $container): array => (array) $container->get(ConfigRepositoryInterface::class)->get('studio.limits.founding_50'),
            'proLimits' => fn (ContainerInterface $container): array => (array) $container->get(ConfigRepositoryInterface::class)->get('studio.limits.pro'),
        ],
        StudioConnectionManager::class => [
            'agentUsername' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('studio.agent.username'),
            'agentPassword' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('studio.agent.password'),
            'applicationName' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('studio.agent.application_name'),
            'connectionFactory' => function (ContainerInterface $container): Closure {
                $config = $container->get(ConfigRepositoryInterface::class);
                $host = (string) $config->get('studio.agent.host');
                $port = (int) $config->get('studio.agent.port');

                return static function (string $database, string $username, string $password, string $applicationName) use ($host, $port): PDO {
                    $safeApp = preg_replace('/[^a-zA-Z0-9._-]/', '', $applicationName) ?: 'utomo-studio';

                    return new PDO(
                        sprintf('pgsql:host=%s;port=%d;dbname=%s;application_name=%s', $host, $port, $database, $safeApp),
                        $username,
                        $password,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                    );
                };
            },
        ],
    ],
];
