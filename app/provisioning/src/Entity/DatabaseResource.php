<?php

declare(strict_types=1);

namespace App\Provisioning\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('database_resources')]
#[Index(['tenant_id', 'project_id'])]
class DatabaseResource extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36)]
    public string $projectId;

    #[Column(type: 'varchar', length: 64)]
    public string $logicalName;

    #[Column(type: 'varchar', length: 63)]
    public string $dbName;

    #[Column(type: 'varchar', length: 63)]
    public string $roleName;

    #[Column(type: 'int')]
    public int $generation;

    #[Column(type: 'varchar', length: 20)]
    public string $status;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $activatedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
