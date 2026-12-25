<?php

declare(strict_types=1);

namespace App\Identity\Provider;

use App\Identity\Contract\OidcProviderInterface;
use App\Identity\Dto\OidcIdentityPayload;
use App\Identity\Enum\OidcProvider;
use App\Identity\Exception\AuthenticationException;
use Marko\Core\Exceptions\UnsupportedFeatureException;

class GitHubOidcProvider implements OidcProviderInterface
{
    public function __construct(
        private readonly ?string $clientId = null,
        private readonly ?string $clientSecret = null,
    ) {}

    public function provider(): OidcProvider
    {
        return OidcProvider::GitHub;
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
            'scope' => 'read:user user:email',
            'state' => $state,
            'nonce' => $nonce,
        ]);

        return 'https://github.com/login/oauth/authorize?' . $query;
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
            feature: 'Live GitHub OAuth code exchange',
            driver: self::class,
            suggestion: 'Configure an HTTP client adapter or test fake implementing OidcProviderInterface for code exchange.',
        );
    }
}
