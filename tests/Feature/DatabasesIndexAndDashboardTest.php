<?php

declare(strict_types=1);

use App\Identity\Contract\SignupServiceInterface;
use App\Ui\Http\DashboardController;
use Marko\Core\Application;
use Marko\Routing\Http\Request;
use Marko\Routing\UrlGeneratorInterface;
use Marko\Session\Contracts\SessionInterface;

it('registers the dedicated /databases route and redirects unauthenticated users to /login', function (): void {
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

    /** @var UrlGeneratorInterface $urls */
    $urls = $app->container->get(UrlGeneratorInterface::class);
    expect($urls->route('databases.index'))->toBe('/databases');

    /** @var DashboardController $controller */
    $controller = $app->container->get(DashboardController::class);
    $request = new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/databases']);
    $response = $controller->databases($request);

    expect($response->statusCode())->toBe(303);
    expect($response->headers()['Location'] ?? null)->toBe('/login');
});

it('renders Dashboard and /databases cleanly for authenticated principals using AdmissionGateInterface', function (): void {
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

    /** @var SignupServiceInterface $signup */
    $signup = $app->container->get(SignupServiceInterface::class);
    $email = 'dash-smoke-' . bin2hex(random_bytes(5)) . '@utomo.app';
    $created = $signup->signup($email, 'SecurePassphrase123!', 'Dash Smoke');

    $session->set('auth_session_id', $created['session_id']);
    $session->set('principal_id', $created['principal_id']);
    $session->set('tenant_id', $created['tenant_id']);

    /** @var DashboardController $controller */
    $controller = $app->container->get(DashboardController::class);

    $dashRes = $controller->index(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'HTTP_X_INERTIA' => 'true']));
    expect($dashRes->statusCode())->toBe(200);
    $dashPayload = json_decode($dashRes->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($dashPayload['component'])->toBe('Dashboard');
    expect($dashPayload['props']['admissionPaused'])->toBeBool();
    expect($dashPayload['props']['summary']['membersTotal'])->toBe(1);

    $dbRes = $controller->databases(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/databases', 'HTTP_X_INERTIA' => 'true']));
    expect($dbRes->statusCode())->toBe(200);
    $dbPayload = json_decode($dbRes->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($dbPayload['component'])->toBe('Databases/Index');
    expect($dbPayload['props']['admissionPaused'])->toBeBool();
});
