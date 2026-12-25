<?php

declare(strict_types=1);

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
