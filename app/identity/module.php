<?php

declare(strict_types=1);

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\EmailVerificationServiceInterface;
use App\Identity\Contract\OidcAuthServiceInterface;
use App\Identity\Contract\OidcProviderInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Identity\Provider\GitHubOidcProvider;
use App\Identity\Provider\GoogleOidcProvider;
use App\Identity\Service\AuthService;
use App\Identity\Service\EmailVerificationService;
use App\Identity\Service\OidcAuthService;
use App\Identity\Service\SignupService;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Core\Container\ContainerInterface;

return [
    'bindings' => [
        AuthServiceInterface::class => AuthService::class,
        SignupServiceInterface::class => SignupService::class,
        EmailVerificationServiceInterface::class => EmailVerificationService::class,
        OidcProviderInterface::class => GitHubOidcProvider::class,
        OidcAuthServiceInterface::class => OidcAuthService::class,
    ],
    'arguments' => [
        GitHubOidcProvider::class => [
            'clientId' => static function (ContainerInterface $c): ?string {
                $val = $c->get(ConfigRepositoryInterface::class)->get('oidc.github.client_id');

                return is_string($val) ? $val : null;
            },
            'clientSecret' => static function (ContainerInterface $c): ?string {
                $val = $c->get(ConfigRepositoryInterface::class)->get('oidc.github.client_secret');

                return is_string($val) ? $val : null;
            },
        ],
        GoogleOidcProvider::class => [
            'clientId' => static function (ContainerInterface $c): ?string {
                $val = $c->get(ConfigRepositoryInterface::class)->get('oidc.google.client_id');

                return is_string($val) ? $val : null;
            },
            'clientSecret' => static function (ContainerInterface $c): ?string {
                $val = $c->get(ConfigRepositoryInterface::class)->get('oidc.google.client_secret');

                return is_string($val) ? $val : null;
            },
        ],
        OidcAuthService::class => [
            'providers' => static fn (ContainerInterface $c): array => [
                $c->get(GitHubOidcProvider::class),
                $c->get(GoogleOidcProvider::class),
            ],
        ],
    ],
];
