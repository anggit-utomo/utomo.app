<?php

declare(strict_types=1);

namespace App\Provisioning\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('idempotency_records')]
class IdempotencyRecord extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36, primaryKey: true, references: 'principals.id', onDelete: 'RESTRICT')]
    public string $principalId;

    #[Column(type: 'varchar', length: 80, primaryKey: true)]
    public string $action;

    #[Column(type: 'varchar', length: 64, primaryKey: true)]
    public string $keyDigest;

    #[Column(type: 'varchar', length: 64)]
    public string $payloadFingerprint;

    #[Column(type: 'varchar', length: 36, references: 'operation_intents.id', onDelete: 'RESTRICT')]
    public string $operationIntentId;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
