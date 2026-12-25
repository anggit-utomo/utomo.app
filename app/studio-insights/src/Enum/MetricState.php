<?php

declare(strict_types=1);

namespace App\StudioInsights\Enum;

enum MetricState: string
{
    case Value = 'value';
    case Absent = 'absent';
    case Stale = 'stale';
    case Denied = 'denied';
    case Unknown = 'unknown';
}
