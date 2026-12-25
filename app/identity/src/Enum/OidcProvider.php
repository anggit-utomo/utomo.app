<?php

declare(strict_types=1);

namespace App\Identity\Enum;

enum OidcProvider: string
{
    case GitHub = 'github';
    case Google = 'google';
}
