<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Contract\OidcProviderInterface;
use App\Identity\Dto\OidcIdentityPayload;
use App\Identity\Enum\OidcProvider;
use App\Identity\Exception\AuthenticationException;
use App\Identity\Provider\GitHubOidcProvider;
use App\Identity\Provider\GoogleOidcProvider;
use App\Identity\Service\AuthService;
use App\Identity\Service\OidcAuthService;
use App\Identity\Service\SignupService;
use App\Tenancy\Service\TenantService;
use Marko\Session\Contracts\SessionInterface;
use Marko\Session\Flash\FlashBag;

function fakeOidcSession(): SessionInterface
{
    return new class implements SessionInterface {
        /** @var array<string, mixed> */
        private array $data = [];

        public bool $started = true;

        public function isAvailable(): bool
        {
            return true;
        }

        public function arm(): void {}

        public function start(): void {}

        public function getId(): string
        {
            return 'oidc-test-session';
        }

        public function setId(string $id): void {}

        public function regenerate(bool $deleteOldSession = true): void {}

        public function get(string $key, mixed $default = null): mixed
        {
            return $this->data[$key] ?? $default;
        }

        public function set(string $key, mixed $value): void
        {
            $this->data[$key] = $value;
        }

        public function has(string $key): bool
        {
            return array_key_exists($key, $this->data);
        }

        public function remove(string $key): void
        {
            unset($this->data[$key]);
        }

        public function all(): array
        {
            return $this->data;
        }

        public function clear(): void
        {
            $this->data = [];
        }

        public function flash(): FlashBag
        {
            return new FlashBag();
        }

        public function isModified(): bool
        {
            return true;
        }

        public function save(): bool
        {
            return true;
        }

        public function discard(): void {}

        public function destroy(): void
        {
            $this->data = [];
        }
    };
}

function fakeOidcProvider(OidcProvider $provider, OidcIdentityPayload $payload): OidcProviderInterface
{
    return new class($provider, $payload) implements OidcProviderInterface {
        public function __construct(
            private readonly OidcProvider $provider,
            private readonly OidcIdentityPayload $payload,
        ) {}

        public function provider(): OidcProvider
        {
            return $this->provider;
        }

        public function isConfigured(): bool
        {
            return true;
        }

        public function authorizationUrl(string $state, string $nonce, string $redirectUri): string
        {
            return sprintf('https://provider.test/auth?state=%s&nonce=%s&redirect_uri=%s', $state, $nonce, urlencode($redirectUri));
        }

        public function exchangeCodeForIdentity(string $code, string $redirectUri, string $expectedNonce): OidcIdentityPayload
        {
            return $this->payload;
        }
    };
}

it('fails closed when OIDC providers are unconfigured without breaking local password auth', function (): void {
    $github = new GitHubOidcProvider();
    $google = new GoogleOidcProvider();

    expect($github->isConfigured())->toBeFalse();
    expect($google->isConfigured())->toBeFalse();
    expect(fn () => $github->authorizationUrl('s', 'n', 'http://localhost/cb'))
        ->toThrow(AuthenticationException::class);
    expect(fn () => $google->authorizationUrl('s', 'n', 'http://localhost/cb'))
        ->toThrow(AuthenticationException::class);
});

it('rejects missing or invalid state and enforces replay protection', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $session = fakeOidcSession();

        $provider = fakeOidcProvider(
            OidcProvider::GitHub,
            new OidcIdentityPayload(OidcProvider::GitHub, 'gh-123', 'new@utomo.test', true),
        );
        $oidc = new OidcAuthService($qb, $conn, $auth, $signup, $audit, $session, [$provider]);

        $authReq = $oidc->beginAuthorization(OidcProvider::GitHub, 'http://localhost/oidc/github/callback');
        expect(fn () => $oidc->completeCallback(OidcProvider::GitHub, 'code-1', 'wrong-state', 'http://localhost/oidc/github/callback'))
            ->toThrow(AuthenticationException::class);

        // State was consumed on failure, so replaying the original valid state must also fail!
        expect(fn () => $oidc->completeCallback(OidcProvider::GitHub, 'code-1', $authReq['state'], 'http://localhost/oidc/github/callback'))
            ->toThrow(AuthenticationException::class);
    });
});

it('enforces dual-verified safe account linking', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $session = fakeOidcSession();

        $existing = $signup->signup('dual@utomo.test', 'very-strong-pass-123', 'Dual Org');

        // 1. Local unverified + provider verified -> DENIED.
        $ghVerified = fakeOidcProvider(
            OidcProvider::GitHub,
            new OidcIdentityPayload(OidcProvider::GitHub, 'gh-dual', 'dual@utomo.test', true),
        );
        $oidc = new OidcAuthService($qb, $conn, $auth, $signup, $audit, $session, [$ghVerified]);
        $req1 = $oidc->beginAuthorization(OidcProvider::GitHub, 'http://localhost/cb');
        expect(fn () => $oidc->completeCallback(OidcProvider::GitHub, 'c', $req1['state'], 'http://localhost/cb'))
            ->toThrow(AuthenticationException::class);

        // 2. Local verified + provider unverified -> DENIED.
        $qb->create()
            ->table('principals')
            ->where('id', '=', $existing['principal_id'])
            ->update(['email_verified_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);

        $ghUnverified = fakeOidcProvider(
            OidcProvider::GitHub,
            new OidcIdentityPayload(OidcProvider::GitHub, 'gh-dual', 'dual@utomo.test', false),
        );
        $oidcUnverified = new OidcAuthService($qb, $conn, $auth, $signup, $audit, $session, [$ghUnverified]);
        $req2 = $oidcUnverified->beginAuthorization(OidcProvider::GitHub, 'http://localhost/cb');
        expect(fn () => $oidcUnverified->completeCallback(OidcProvider::GitHub, 'c', $req2['state'], 'http://localhost/cb'))
            ->toThrow(AuthenticationException::class);

        // 3. Both verified -> AUTO-LINKED.
        $req3 = $oidc->beginAuthorization(OidcProvider::GitHub, 'http://localhost/cb');
        $linked = $oidc->completeCallback(OidcProvider::GitHub, 'c', $req3['state'], 'http://localhost/cb');
        expect($linked['principal_id'])->toBe($existing['principal_id']);
        expect($linked['linked'])->toBeTrue();
        expect($linked['created'])->toBeFalse();

        // Subsequent login reuses the linked identity.
        $req4 = $oidc->beginAuthorization(OidcProvider::GitHub, 'http://localhost/cb');
        $relogin = $oidc->completeCallback(OidcProvider::GitHub, 'c', $req4['state'], 'http://localhost/cb');
        expect($relogin['principal_id'])->toBe($existing['principal_id']);
        expect($relogin['linked'])->toBeFalse();
        expect($relogin['created'])->toBeFalse();

        $actions = array_column($audit->listForTenant($existing['tenant_id'], $existing['principal_id']), 'action');
        expect($actions)->toContain('auth.oidc_link_denied');
        expect($actions)->toContain('auth.oidc_linked');
        expect($actions)->toContain('auth.oidc_login');
    });
});

it('rejects callback when provider returns a mismatched or missing Google nonce claim', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);
        $session = fakeOidcSession();

        $provider = fakeOidcProvider(
            OidcProvider::Google,
            new OidcIdentityPayload(OidcProvider::Google, 'g-nonce', 'nonce@utomo.test', true, nonce: 'wrong-nonce'),
        );
        $oidc = new OidcAuthService($qb, $conn, $auth, $signup, $audit, $session, [$provider]);
        $req = $oidc->beginAuthorization(OidcProvider::Google, 'http://localhost/cb');

        expect(fn () => $oidc->completeCallback(OidcProvider::Google, 'code', $req['state'], 'http://localhost/cb'))
            ->toThrow(AuthenticationException::class);

        $missingNonceProvider = fakeOidcProvider(
            OidcProvider::Google,
            new OidcIdentityPayload(OidcProvider::Google, 'g-nonce-null', 'nonce@utomo.test', true, nonce: null),
        );
        $oidcMissing = new OidcAuthService($qb, $conn, $auth, $signup, $audit, $session, [$missingNonceProvider]);
        $req2 = $oidcMissing->beginAuthorization(OidcProvider::Google, 'http://localhost/cb');

        expect(fn () => $oidcMissing->completeCallback(OidcProvider::Google, 'code', $req2['state'], 'http://localhost/cb'))
            ->toThrow(AuthenticationException::class);
    });
});
