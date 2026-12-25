<?php

declare(strict_types=1);

namespace App\StudioSql\Enum;

enum SqlExecutionMode: string
{
    case ReadOnly = 'read_only';
    case ReadWrite = 'read_write';
}
