<?php

declare(strict_types=1);

namespace App\Audit\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('audit_events')]
#[Index(['tenant_id', 'created_at'])]
class AuditEvent extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36, nullable: true, references: 'principals.id', onDelete: 'RESTRICT')]
    public ?string $principalId = null;

    #[Column(type: 'varchar', length: 80)]
    public string $action;

    #[Column(type: 'varchar', length: 40)]
    public string $targetType;

    #[Column(type: 'varchar', length: 36, nullable: true)]
    public ?string $targetId = null;

    #[Column(type: 'int', nullable: true)]
    public ?int $targetGeneration = null;

    #[Column(type: 'varchar', length: 32)]
    public string $outcome;

    #[Column(type: 'jsonb', default: '{}')]
    public string $metadataJson = '{}';

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
