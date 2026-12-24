<?php

declare(strict_types=1);

namespace App\Identity\Entity;

use DateTimeImmutable;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Index;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('email_verification_tokens')]
#[Index(['principal_id'])]
class EmailVerificationToken extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 36, references: 'principals.id', onDelete: 'CASCADE')]
    public string $principalId;

    #[Column(type: 'varchar', length: 64, unique: true)]
    public string $tokenDigest;

    #[Column(type: 'timestamptz')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $usedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
