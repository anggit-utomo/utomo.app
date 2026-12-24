<?php

declare(strict_types=1);

namespace App\Provisioning\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('outcome_evidences')]
class OutcomeEvidence extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, nullable: true, references: 'operation_intents.id', onDelete: 'RESTRICT')]
    public ?string $operationIntentId = null;

    #[Column(type: 'varchar', length: 36)]
    public string $databaseResourceId;

    #[Column(type: 'int')]
    public int $generation;

    #[Column(type: 'varchar', length: 32)]
    public string $evidenceType;

    #[Column(type: 'jsonb')]
    public string $summaryJson;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $observedAt;
}
