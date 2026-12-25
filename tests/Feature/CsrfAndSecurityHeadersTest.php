<?php

declare(strict_types=1);

use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Session\Contracts\SessionInterface;
use Marko\Session\Flash\FlashBag;

function fakeSessionForCsrf(array $initial = []): SessionInterface
{
    return new class($initial) implements SessionInterface {
        /** @var array<string, mixed> */
        private array $data;

        public function __construct(array $initial)
        {
            $this->data = $initial;
        }

        public bool $started = true;

        public function isAvailable(): bool
        {
            return true;
        }

        public function arm(): void {}

        public function start(): void
        {
            $this->started = true;
        }

        public function getId(): string
        {
            return 'test-session-id';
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

it('rejects state-changing POST requests without a CSRF token with 419', function (): void {
    $expected = str_repeat('a', 64);
    $session = fakeSessionForCsrf([CsrfMiddleware::SESSION_KEY => $expected]);
    $middleware = new CsrfMiddleware($session);

    $request = new Request(server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/databases']);
    $called = false;
    $response = $middleware->handle($request, function () use (&$called): Response {
        $called = true;

        return Response::json(['ok' => true]);
    });

    expect($called)->toBeFalse();
    expect($response->statusCode())->toBe(419);
});

it('rejects state-changing POST requests with an invalid CSRF token with 419', function (): void {
    $expected = str_repeat('a', 64);
    $session = fakeSessionForCsrf([CsrfMiddleware::SESSION_KEY => $expected]);
    $middleware = new CsrfMiddleware($session);

    $request = new Request(server: [
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/databases',
        'HTTP_X_CSRF_TOKEN' => str_repeat('b', 64),
    ]);
    $called = false;
    $response = $middleware->handle($request, function () use (&$called): Response {
        $called = true;

        return Response::json(['ok' => true]);
    });

    expect($called)->toBeFalse();
    expect($response->statusCode())->toBe(419);
});

it('allows POST requests with a valid X-CSRF-Token header or _csrf body field', function (): void {
    $expected = str_repeat('a', 64);
    $session = fakeSessionForCsrf([CsrfMiddleware::SESSION_KEY => $expected]);
    $middleware = new CsrfMiddleware($session);

    $headerReq = new Request(server: [
        'REQUEST_METHOD' => 'POST',
        'REQUEST_URI' => '/databases',
        'HTTP_X_CSRF_TOKEN' => $expected,
    ]);
    $headerRes = $middleware->handle($headerReq, fn (): Response => Response::json(['ok' => true]));
    expect($headerRes->statusCode())->toBe(200);

    $bodyReq = new Request(
        server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/login'],
        post: [CsrfMiddleware::BODY_FIELD => $expected],
    );
    $bodyRes = $middleware->handle($bodyReq, fn (): Response => Response::json(['ok' => true]));
    expect($bodyRes->statusCode())->toBe(200);
});

it('generates and stores a CSRF token on GET requests', function (): void {
    $session = fakeSessionForCsrf();
    $middleware = new CsrfMiddleware($session);

    $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login']);
    $response = $middleware->handle($request, fn (): Response => Response::html('<h1>Login</h1>'));

    expect($response->statusCode())->toBe(200);
    $token = $session->get(CsrfMiddleware::SESSION_KEY);
    expect($token)->toBeString();
    expect(strlen($token))->toBe(64);
});

it('attaches baseline security headers to both HTML and JSON responses', function (): void {
    $middleware = new SecurityHeadersMiddleware();

    $htmlResponse = $middleware->handle(
        new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login']),
        fn (): Response => Response::html('<h1>Login</h1>'),
    );
    $jsonResponse = $middleware->handle(
        new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/healthz']),
        fn (): Response => Response::json(['status' => 'ok']),
    );

    foreach ([$htmlResponse, $jsonResponse] as $response) {
        $headers = $response->headers();
        expect($headers['X-Content-Type-Options'] ?? null)->toBe('nosniff');
        expect($headers['X-Frame-Options'] ?? null)->toBe('DENY');
        expect($headers['Referrer-Policy'] ?? null)->toBe('strict-origin-when-cross-origin');
        expect($headers['Content-Security-Policy'] ?? '')->toContain("default-src 'self'");
        expect($headers['Content-Security-Policy'] ?? '')->toContain("frame-ancestors 'none'");
    }
});
