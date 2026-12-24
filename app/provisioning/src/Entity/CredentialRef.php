<?php

declare(strict_types=1);

namespace App\Provisioning\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('credential_refs')]
class CredentialRef extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36)]
    public string $databaseResourceId;

    #[Column(type: 'int')]
    public int $generation;

    #[Column(type: 'int')]
    public int $version;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $revokedAt = null;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $revocationVerifiedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
