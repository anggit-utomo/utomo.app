<?php

declare(strict_types=1);

namespace App\Provisioning\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('operation_intents')]
#[Index(['tenant_id', 'status'])]
class OperationIntent extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36, references: 'principals.id', onDelete: 'RESTRICT')]
    public string $principalId;

    #[Column(type: 'varchar', length: 80)]
    public string $action;

    #[Column(type: 'varchar', length: 36, nullable: true)]
    public ?string $targetResourceId = null;

    #[Column(type: 'int', nullable: true)]
    public ?int $targetGeneration = null;

    #[Column(type: 'varchar', length: 24)]
    public string $status;

    #[Column(type: 'boolean', default: false)]
    public bool $safeToRedispatch = false;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $updatedAt;
}
