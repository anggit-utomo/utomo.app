<?php

declare(strict_types=1);

namespace App\Provisioning\Enum;

enum OperationIntentStatus: string
{
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case OutcomeUnknown = 'outcome_unknown';
}
