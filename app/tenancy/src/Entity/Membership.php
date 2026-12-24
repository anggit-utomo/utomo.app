<?php

declare(strict_types=1);

namespace App\Tenancy\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('memberships')]
class Membership extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true, references: 'tenants.id', onDelete: 'CASCADE')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36, primaryKey: true, references: 'principals.id', onDelete: 'CASCADE')]
    public string $principalId;

    #[Column(type: 'varchar', length: 16)]
    public string $role;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
