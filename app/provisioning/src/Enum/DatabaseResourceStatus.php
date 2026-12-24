<?php

declare(strict_types=1);

namespace App\Provisioning\Enum;

enum DatabaseResourceStatus: string
{
    case Provisioning = 'provisioning';
    case Ready = 'ready';
    case Unknown = 'unknown';
    case Suspended = 'suspended';
    case Deleted = 'deleted';
}
