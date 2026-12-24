<?php

declare(strict_types=1);

use App\Backup\Contract\BackupCoordinatorInterface;
use App\Backup\Contract\BackupDestinationInterface;
use App\Backup\Driver\S3BackupDestination;
use App\Backup\Service\BackupCoordinator;

return [
    'bindings' => [
        BackupDestinationInterface::class => S3BackupDestination::class,
        BackupCoordinatorInterface::class => BackupCoordinator::class,
    ],
];
