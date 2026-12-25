<?php

declare(strict_types=1);

namespace App\Identity\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\OidcAuthServiceInterface;
use App\Identity\Contract\OidcProviderInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Identity\Enum\OidcProvider;
use App\Identity\Exception\AuthenticationException;
use App\Provisioning\Support\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Session\Contracts\SessionInterface;

class OidcAuthService implements OidcAuthServiceInterface
{
    private const string STATE_SESSION_PREFIX = '_oidc_state_';

    private const string NONCE_SESSION_PREFIX = '_oidc_nonce_';

    /** @var array<string, OidcProviderInterface> */
    private readonly array $providers;

    /**
     * @param list<OidcProviderInterface> $providers
     */
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly AuthServiceInterface $auth,
        private readonly SignupServiceInterface $signup,
        private readonly AuditLoggerInterface $audit,
        private readonly SessionInterface $session,
        array $providers = [],
    ) {
        $map = [];
        foreach ($providers as $provider) {
            $map[$provider->provider()->value] = $provider;
        }
        $this->providers = $map;
    }

    /**
     * @return array{url: string, state: string, nonce: string}
     */
    public function beginAuthorization(
        OidcProvider $provider,
        string $redirectUri,
    ): array {
        $driver = $this->resolveProvider($provider);
        if (!$driver->isConfigured()) {
            throw AuthenticationException::oidcProviderNotConfigured($provider->value);
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));

        $this->session->set(self::STATE_SESSION_PREFIX . $provider->value, $state);
        $this->session->set(self::NONCE_SESSION_PREFIX . $provider->value, $nonce);

        return [
            'url' => $driver->authorizationUrl($state, $nonce, $redirectUri),
            'state' => $state,
            'nonce' => $nonce,
        ];
    }

    /**
     * @return array{principal_id: string, session_id: string, linked: bool, created: bool}
     */
    public function completeCallback(
        OidcProvider $provider,
        string $code,
        string $state,
        string $redirectUri,
    ): array {
        $stateKey = self::STATE_SESSION_PREFIX . $provider->value;
        $nonceKey = self::NONCE_SESSION_PREFIX . $provider->value;

        $expectedState = $this->session->get($stateKey);
        $expectedNonce = $this->session->get($nonceKey);

        // Consume immediately to prevent replay attacks.
        $this->session->remove($stateKey);
        $this->session->remove($nonceKey);

        if (!is_string($expectedState) || $expectedState === '' || !hash_equals($expectedState, $state)) {
            throw AuthenticationException::oidcInvalidState();
        }

        if (!is_string($expectedNonce) || $expectedNonce === '') {
            throw AuthenticationException::oidcInvalidNonce();
        }

        $driver = $this->resolveProvider($provider);
        if (!$driver->isConfigured()) {
            throw AuthenticationException::oidcProviderNotConfigured($provider->value);
        }

        $identity = $driver->exchangeCodeForIdentity($code, $redirectUri, $expectedNonce);
        if ($provider === OidcProvider::Google && $identity->nonce === null) {
            throw AuthenticationException::oidcInvalidNonce();
        }
        if ($identity->nonce !== null && !hash_equals($expectedNonce, $identity->nonce)) {
            throw AuthenticationException::oidcInvalidNonce();
        }
        $normalizedEmail = strtolower(trim($identity->email));

        /** @var array{status: string, principal_id: ?string, tenant_id: ?string, linked: bool, created: bool, reason_code: ?string} $resolved */
        $resolved = $this->transactions->transaction(function () use ($identity, $normalizedEmail): array {
            $existingLink = $this->queryBuilder->create()
                ->table('oidc_identities')
                ->select('principal_id')
                ->where('provider', '=', $identity->provider)
                ->where('provider_subject', '=', $identity->subject)
                ->lockForUpdate()
                ->first();

            if ($existingLink !== null) {
                $principalId = (string) $existingLink['principal_id'];
                $tenantId = $this->findPrimaryTenantId($principalId);

                return [
                    'status' => 'ok',
                    'principal_id' => $principalId,
                    'tenant_id' => $tenantId,
                    'linked' => false,
                    'created' => false,
                    'reason_code' => null,
                ];
            }

            $existingPrincipal = $this->queryBuilder->create()
                ->table('principals')
                ->select('id', 'email_verified_at')
                ->whereRaw('LOWER("email") = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if ($existingPrincipal !== null) {
                $principalId = (string) $existingPrincipal['id'];
                $localVerified = $existingPrincipal['email_verified_at'] !== null;
                $tenantId = $this->findPrimaryTenantId($principalId);

                // Dual-verified safe account linking: BOTH sides must be verified.
                if (!$localVerified || !$identity->emailVerified) {
                    return [
                        'status' => 'denied',
                        'principal_id' => $principalId,
                        'tenant_id' => $tenantId,
                        'linked' => false,
                        'created' => false,
                        'reason_code' => !$localVerified ? 'local_email_unverified' : 'provider_email_unverified',
                    ];
                }

                $this->queryBuilder->create()
                    ->table('oidc_identities')
                    ->insert([
                        'id' => Uuid::v4(),
                        'principal_id' => $principalId,
                        'provider' => $identity->provider,
                        'provider_subject' => $identity->subject,
                        'provider_email' => $normalizedEmail,
                        'email_verified' => true,
                    ]);

                return [
                    'status' => 'ok',
                    'principal_id' => $principalId,
                    'tenant_id' => $tenantId,
                    'linked' => true,
                    'created' => false,
                    'reason_code' => null,
                ];
            }

            // Create a new principal with a random unusable password hash & personal tenant.
            $signupResult = $this->signup->signup(
                $normalizedEmail,
                bin2hex(random_bytes(32)),
                'Personal',
            );

            if ($identity->emailVerified) {
                $this->queryBuilder->create()
                    ->table('principals')
                    ->where('id', '=', $signupResult['principal_id'])
                    ->update(['email_verified_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);
            }

            $this->queryBuilder->create()
                ->table('oidc_identities')
                ->insert([
                    'id' => Uuid::v4(),
                    'principal_id' => $signupResult['principal_id'],
                    'provider' => $identity->provider,
                    'provider_subject' => $identity->subject,
                    'provider_email' => $normalizedEmail,
                    'email_verified' => $identity->emailVerified,
                ]);

            return [
                'status' => 'ok',
                'principal_id' => $signupResult['principal_id'],
                'tenant_id' => $signupResult['tenant_id'],
                'linked' => false,
                'created' => true,
                'reason_code' => null,
            ];
        });

        if ($resolved['status'] === 'denied') {
            if ($resolved['tenant_id'] !== null && $resolved['principal_id'] !== null && $resolved['reason_code'] !== null) {
                $this->audit->record(
                    id: Uuid::v4(),
                    tenantId: $resolved['tenant_id'],
                    principalId: $resolved['principal_id'],
                    action: 'auth.oidc_link_denied',
                    targetType: 'oidc_identity',
                    targetId: $provider->value,
                    targetGeneration: null,
                    outcome: 'denied',
                    metadata: [
                        'reason_code' => $resolved['reason_code'],
                        'method' => $provider->value,
                    ],
                );
            }

            throw AuthenticationException::oidcUnsafeAccountLink();
        }

        $sessionId = $this->auth->issueSession($resolved['principal_id']);

        if ($resolved['tenant_id'] !== null) {
            $action = $resolved['created']
                ? 'auth.oidc_signup'
                : ($resolved['linked'] ? 'auth.oidc_linked' : 'auth.oidc_login');

            $this->audit->record(
                id: Uuid::v4(),
                tenantId: $resolved['tenant_id'],
                principalId: $resolved['principal_id'],
                action: $action,
                targetType: 'oidc_identity',
                targetId: $provider->value,
                targetGeneration: null,
                outcome: 'succeeded',
                metadata: [
                    'method' => $provider->value,
                    'verified' => $identity->emailVerified,
                ],
            );
        }

        return [
            'principal_id' => $resolved['principal_id'],
            'session_id' => $sessionId,
            'linked' => $resolved['linked'],
            'created' => $resolved['created'],
        ];
    }

    private function resolveProvider(OidcProvider $provider): OidcProviderInterface
    {
        if (!isset($this->providers[$provider->value])) {
            throw AuthenticationException::oidcProviderNotConfigured($provider->value);
        }

        return $this->providers[$provider->value];
    }

    private function findPrimaryTenantId(string $principalId): ?string
    {
        $row = $this->queryBuilder->create()
            ->table('memberships')
            ->select('tenant_id')
            ->where('principal_id', '=', $principalId)
            ->first();

        return $row !== null ? (string) $row['tenant_id'] : null;
    }
}
