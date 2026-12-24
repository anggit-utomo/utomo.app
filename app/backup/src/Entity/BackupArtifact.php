<?php

declare(strict_types=1);

namespace App\Backup\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('backup_artifacts')]
#[Index(['tenant_id', 'database_resource_id', 'generation'])]
class BackupArtifact extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'tenants.id', onDelete: 'RESTRICT')]
    public string $tenantId;

    #[Column(type: 'varchar', length: 36)]
    public string $databaseResourceId;

    #[Column(type: 'int')]
    public int $generation;

    #[Column(type: 'varchar', length: 32)]
    public string $keyVersion;

    #[Column(type: 'varchar', length: 32)]
    public string $destination;

    #[Column(type: 'varchar', length: 255)]
    public string $objectKey;

    #[Column(type: 'varchar', length: 64)]
    public string $ciphertextSha256;

    #[Column(type: 'bigint')]
    public int $byteSize;

    #[Column(type: 'varchar', length: 24)]
    public string $status;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $restoredVerifiedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
