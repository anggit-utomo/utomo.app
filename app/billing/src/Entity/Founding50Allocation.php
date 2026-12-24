<?php

declare(strict_types=1);

namespace App\Billing\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('founding50_allocations')]
class Founding50Allocation extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, unique: true, references: 'principals.id', onDelete: 'RESTRICT')]
    public string $principalId;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'int', unique: true)]
    public int $slotNumber;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $benefitStartedAt = null;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $benefitExpiresAt = null;

    #[Column(type: 'varchar', length: 20)]
    public string $status;

    #[Column(type: 'timestamptz')]
    public DateTimeImmutable $consentedAt;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
