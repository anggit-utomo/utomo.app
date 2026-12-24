<?php

declare(strict_types=1);

namespace App\Backup\Enum;

enum BackupStatus: string
{
    case Pending = 'pending';
    case Uploaded = 'uploaded';
    case Verified = 'verified';
    case RestoredVerified = 'restored_verified';
    case Failed = 'failed';
}
