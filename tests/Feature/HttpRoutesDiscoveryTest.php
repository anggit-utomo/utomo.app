<?php

declare(strict_types=1);

use Marko\Core\Application;
use Marko\Routing\UrlGeneratorInterface;

it('registers all named HTTP routes for health, auth, Founding 50, database provisioning, and credential lifecycle', function (): void {
    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    /** @var UrlGeneratorInterface $urls */
    $urls = $app->container->get(UrlGeneratorInterface::class);

    expect($urls->route('healthz'))->toBe('/healthz');
    expect($urls->route('login'))->toBe('/login');
    expect($urls->route('login.store'))->toBe('/login');
    expect($urls->route('register'))->toBe('/register');
    expect($urls->route('register.store'))->toBe('/register');
    expect($urls->route('logout'))->toBe('/logout');
    expect($urls->route('verify-email'))->toBe('/verify-email');
    expect($urls->route('dashboard'))->toBe('/');
    expect($urls->route('founding50.claim'))->toBe('/founding50/claim');
    expect($urls->route('databases.store'))->toBe('/databases');
    expect($urls->route('databases.rotate', ['id' => 'db-123']))->toBe('/databases/db-123/rotate');
    expect($urls->route('databases.revoke', ['id' => 'db-123']))->toBe('/databases/db-123/revoke');
});
