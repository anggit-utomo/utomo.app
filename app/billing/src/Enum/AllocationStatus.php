<?php

declare(strict_types=1);

namespace App\Billing\Enum;

enum AllocationStatus: string
{
    case Reserved = 'reserved';
    case Active = 'active';
    case ExpiredGrace = 'expired_grace';
}
