<?php

declare(strict_types=1);

use App\Ui\Http\AuthController;
use Marko\Core\Application;
use Marko\Routing\Http\Request;
use Marko\Routing\UrlGeneratorInterface;
use Marko\Session\Contracts\SessionInterface;

function bootAppWithStartedSession(): array
{
    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    /** @var SessionInterface $session */
    $session = $app->container->get(SessionInterface::class);
    $session->arm();
    $session->start();

    return [$app, $session];
}

afterEach(function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
});

it('registers email verification resend route and renders Inertia Auth/VerifyEmail on invalid token', function (): void {
    [$app] = bootAppWithStartedSession();

    /** @var UrlGeneratorInterface $urls */
    $urls = $app->container->get(UrlGeneratorInterface::class);
    expect($urls->route('verify-email.resend'))->toBe('/email/verification/resend');

    /** @var AuthController $controller */
    $controller = $app->container->get(AuthController::class);
    $request = new Request(
        server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/verify-email?token=invalid-token-123',
            'HTTP_X_INERTIA' => 'true',
        ],
        query: ['token' => 'invalid-token-123'],
    );

    $response = $controller->verifyEmail($request, 'invalid-token-123');
    expect($response->statusCode())->toBe(422);
    expect($response->headers()['X-Inertia'] ?? null)->toBe('true');

    $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($payload['component'])->toBe('Auth/VerifyEmail');
    expect($payload['props']['verified'])->toBeFalse();
    expect($payload['props']['error'])->toBe('This verification link is invalid or has expired.');
});

it('re-renders Auth/Login with 422 and generic error on invalid credentials', function (): void {
    [$app] = bootAppWithStartedSession();

    /** @var AuthController $controller */
    $controller = $app->container->get(AuthController::class);
    $request = new Request(
        server: [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/login',
            'HTTP_X_INERTIA' => 'true',
        ],
    );

    $response = $controller->login($request, 'nonexistent@utomo.app', 'wrong-password-123');
    expect($response->statusCode())->toBe(422);
    expect($response->headers()['X-Inertia'] ?? null)->toBe('true');

    $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($payload['component'])->toBe('Auth/Login');
    expect($payload['props']['errors']['email'] ?? null)->toBe('Invalid email or password.');
    expect($payload['props']['old']['email'] ?? null)->toBe('nonexistent@utomo.app');
});

it('re-renders Auth/Register with 422 and field error on weak password', function (): void {
    [$app] = bootAppWithStartedSession();

    /** @var AuthController $controller */
    $controller = $app->container->get(AuthController::class);
    $request = new Request(
        server: [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/register',
            'HTTP_X_INERTIA' => 'true',
        ],
    );

    $response = $controller->register($request, 'weak@utomo.app', 'short', 'Acme');
    expect($response->statusCode())->toBe(422);
    expect($response->headers()['X-Inertia'] ?? null)->toBe('true');

    $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($payload['component'])->toBe('Auth/Register');
    expect($payload['props']['errors']['password'] ?? null)->toBe('Password must be at least 12 characters.');
    expect($payload['props']['old']['email'] ?? null)->toBe('weak@utomo.app');
    expect($payload['props']['old']['tenantName'] ?? null)->toBe('Acme');
});

it('clears auth session keys cleanly on logout and redirects to /login', function (): void {
    [$app, $session] = bootAppWithStartedSession();

    $session->set('auth_session_id', 'session-abc');
    $session->set('principal_id', 'principal-abc');
    $session->set('tenant_id', 'tenant-abc');
    $session->set('project_id', 'project-abc');

    /** @var AuthController $controller */
    $controller = $app->container->get(AuthController::class);
    $response = $controller->logout();

    expect($response->statusCode())->toBe(303);
    expect($response->headers()['Location'] ?? null)->toBe('/login');
    expect($session->has('auth_session_id'))->toBeFalse();
    expect($session->has('principal_id'))->toBeFalse();
    expect($session->has('tenant_id'))->toBeFalse();
    expect($session->has('project_id'))->toBeFalse();
});

it('re-renders Auth/Register with 422 when passwordConfirmation does not match', function (): void {
    [$app] = bootAppWithStartedSession();

    /** @var AuthController $controller */
    $controller = $app->container->get(AuthController::class);
    $request = new Request(
        server: [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/register',
            'HTTP_X_INERTIA' => 'true',
        ],
    );

    $response = $controller->register(
        $request,
        'match@utomo.app',
        'super-strong-password-123',
        'Acme',
        'different-password-123',
    );

    expect($response->statusCode())->toBe(422);
    expect($response->headers()['X-Inertia'] ?? null)->toBe('true');

    $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($payload['component'])->toBe('Auth/Register');
    expect($payload['props']['errors']['passwordConfirmation'] ?? null)->toBe('Passwords do not match.');
});
