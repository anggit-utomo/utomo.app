<?php

declare(strict_types=1);

namespace App\Identity\Contract;

use App\Identity\Dto\OidcIdentityPayload;
use App\Identity\Enum\OidcProvider;

interface OidcProviderInterface
{
    public function provider(): OidcProvider;

    public function isConfigured(): bool;

    public function authorizationUrl(
        string $state,
        string $nonce,
        string $redirectUri,
    ): string;

    public function exchangeCodeForIdentity(
        string $code,
        string $redirectUri,
        string $expectedNonce,
    ): OidcIdentityPayload;
}
