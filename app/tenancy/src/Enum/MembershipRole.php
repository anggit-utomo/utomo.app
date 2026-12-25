<?php

declare(strict_types=1);

namespace App\Tenancy\Enum;

enum MembershipRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
}
