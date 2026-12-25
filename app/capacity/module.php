<?php

declare(strict_types=1);

use App\Capacity\Contract\AdmissionGateInterface;
use App\Capacity\Service\NodeCapacityAdmissionGate;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        AdmissionGateInterface::class => NodeCapacityAdmissionGate::class,
    ],
    'arguments' => [
        NodeCapacityAdmissionGate::class => [
            'admissionPaused' => static fn (ContainerInterface $container): bool => (bool) $container->get(ConfigRepositoryInterface::class)->get('capacity.admission_paused'),
            'usableRamMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.usable_ram_mb'),
            'baseOsRamMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.base_os_ram_mb'),
            'workerRamMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.worker_ram_mb'),
            'mgmtRamMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.mgmt_ram_mb'),
            'headroomReserveMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.headroom_reserve_mb'),
            'perDbRamMb' => static fn (ContainerInterface $container): int => (int) $container->get(ConfigRepositoryInterface::class)->get('capacity.per_db_ram_mb'),
            'defaultNodeId' => static fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('capacity.default_node_id'),
        ],
    ],
];
