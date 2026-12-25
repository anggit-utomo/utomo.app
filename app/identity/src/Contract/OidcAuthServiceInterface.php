<?php

declare(strict_types=1);

namespace App\Identity\Contract;

use App\Identity\Enum\OidcProvider;

interface OidcAuthServiceInterface
{
    /**
     * @return array{url: string, state: string, nonce: string}
     */
    public function beginAuthorization(
        OidcProvider $provider,
        string $redirectUri,
    ): array;

    /**
     * @return array{principal_id: string, session_id: string, linked: bool, created: bool}
     */
    public function completeCallback(
        OidcProvider $provider,
        string $code,
        string $state,
        string $redirectUri,
    ): array;
}
