<?php

declare(strict_types=1);

namespace App\Identity\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('principal_sessions')]
#[Index(['principal_id'])]
class PrincipalSession extends Entity
{
    #[Column(type: 'varchar', length: 128, primaryKey: true, references: 'sessions.id', onDelete: 'CASCADE')]
    public string $sessionId;

    #[Column(type: 'varchar', length: 36, references: 'principals.id', onDelete: 'CASCADE')]
    public string $principalId;

    #[Column(type: 'timestamptz')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $revokedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
