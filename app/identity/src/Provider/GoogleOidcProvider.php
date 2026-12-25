<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use App\Identity\Contract\OidcProviderInterface;
use App\Identity\Dto\OidcIdentityPayload;
use App\Identity\Enum\OidcProvider;
use App\Identity\Exception\AuthenticationException;
use Marko\Core\Exceptions\UnsupportedFeatureException;

class GoogleOidcProvider implements OidcProviderInterface
{
    public function __construct(
        private readonly ?string $clientId = null,
        private readonly ?string $clientSecret = null,
    ) {}

    public function provider(): OidcProvider
    {
        return OidcProvider::Google;
    }

    public function isConfigured(): bool
    {
        return is_string($this->clientId)
            && $this->clientId !== ''
            && is_string($this->clientSecret)
            && $this->clientSecret !== '';
    }

    public function authorizationUrl(
        string $state,
        string $nonce,
        string $redirectUri,
    ): string {
        if (!$this->isConfigured()) {
            throw AuthenticationException::oidcProviderNotConfigured($this->provider()->value);
        }

        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $query;
    }

    public function exchangeCodeForIdentity(
        string $code,
        string $redirectUri,
        string $expectedNonce,
    ): OidcIdentityPayload {
        if (!$this->isConfigured()) {
            throw AuthenticationException::oidcProviderNotConfigured($this->provider()->value);
        }

        throw UnsupportedFeatureException::forDriver(
            feature: 'Live Google OIDC code exchange',
            driver: self::class,
            suggestion: 'Configure an HTTP client adapter or test fake implementing OidcProviderInterface for code exchange.',
        );
    }
}
