<?php

declare(strict_types=1);

use App\Backup\Contract\BackupCoordinatorInterface;
use App\Backup\Contract\BackupDestinationInterface;
use App\Backup\Contract\BackupEnvelopeInterface;
use App\Backup\Driver\S3BackupDestination;
use App\Backup\Service\AesGcmBackupEnvelope;
use App\Backup\Service\BackupCoordinator;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        BackupEnvelopeInterface::class => AesGcmBackupEnvelope::class,
        BackupDestinationInterface::class => S3BackupDestination::class,
        BackupCoordinatorInterface::class => BackupCoordinator::class,
    ],
    'arguments' => [
        AesGcmBackupEnvelope::class => [
            'encodedKey' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('backup.encryption_key'),
            'keyVersion' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('backup.key_version'),
        ],
        BackupCoordinator::class => [
            'prefix' => fn (ContainerInterface $container): string => (string) $container->get(ConfigRepositoryInterface::class)->get('backup.s3_prefix'),
        ],
    ],
];
