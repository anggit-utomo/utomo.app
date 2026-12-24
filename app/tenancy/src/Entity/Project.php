<?php

declare(strict_types=1);

namespace App\Tenancy\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('projects')]
#[Index(['tenant_id'])]
class Project extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'CASCADE')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 120)]
    public string $name;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
