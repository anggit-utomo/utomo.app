<?php

declare(strict_types=1);

namespace App\Identity\Entity;

use DateTimeImmutable;
use Marko\Core\Attributes\Hidden;
use Marko\Database\Attributes\Column;
use Marko\Database\Attributes\Table;
use Marko\Database\Entity\Entity;

#[Table('principals')]
class Principal extends Entity
{
    #[Column(type: 'varchar', length: 36, primaryKey: true)]
    public string $id;

    #[Column(type: 'varchar', length: 320)]
    public string $email;

    #[Column(type: 'text')]
    #[Hidden]
    public string $passwordHash;

    #[Column(type: 'timestamptz', nullable: true)]
    public ?DateTimeImmutable $emailVerifiedAt = null;

    #[Column(type: 'timestamptz', default: 'CURRENT_TIMESTAMP')]
    public DateTimeImmutable $createdAt;
}
