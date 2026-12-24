<?php

declare(strict_types=1);

namespace App\Notifications\Enum;

enum AlertDeliveryStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    case Acknowledged = 'acknowledged';
}
