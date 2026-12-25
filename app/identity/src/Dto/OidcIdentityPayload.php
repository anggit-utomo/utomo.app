<?php

declare(strict_types=1);

namespace App\Identity\Dto;

use App\Identity\Enum\OidcProvider;

readonly class OidcIdentityPayload
{
    public function __construct(
        public OidcProvider $provider,
        public string $subject,
        public string $email,
        public bool $emailVerified,
        public ?string $nonce = null,
    ) {}
}
