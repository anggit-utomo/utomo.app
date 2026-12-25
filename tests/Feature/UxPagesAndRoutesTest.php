<?php

declare(strict_types=1);

use App\Ui\Http\ActivityController;
use App\Ui\Http\DashboardController;
use App\Ui\Http\MembersController;
use Marko\Core\Application;
use Marko\Routing\Http\Request;
use Marko\Routing\UrlGeneratorInterface;
use Marko\Session\Contracts\SessionInterface;

function bootUxTestApp(): Application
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

    return $app;
}

afterEach(function (): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
});

it('registers routes for database detail, activity, members, and invitation acceptance', function (): void {
    $app = bootUxTestApp();

    /** @var UrlGeneratorInterface $urls */
    $urls = $app->container->get(UrlGeneratorInterface::class);

    expect($urls->route('databases.show', ['id' => 'db-123']))->toBe('/databases/db-123');
    expect($urls->route('activity.index'))->toBe('/activity');
    expect($urls->route('members.index'))->toBe('/members');
    expect($urls->route('members.invitations.store'))->toBe('/members/invitations');
    expect($urls->route('members.invitations.revoke', ['id' => 'inv-1']))->toBe('/members/invitations/inv-1/revoke');
    expect($urls->route('members.role.update', ['principalId' => 'p-1']))->toBe('/members/p-1/role');
    expect($urls->route('members.remove', ['principalId' => 'p-1']))->toBe('/members/p-1/remove');
    expect($urls->route('invitations.accept.show'))->toBe('/invitations/accept');
    expect($urls->route('invitations.accept.store'))->toBe('/invitations/accept');
});

it('redirects unauthenticated requests on detail, activity, and members pages to login', function (): void {
    $app = bootUxTestApp();

    $dashboard = $app->container->get(DashboardController::class);
    $activity = $app->container->get(ActivityController::class);
    $members = $app->container->get(MembersController::class);

    $detailRes = $dashboard->showDatabase(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/databases/db-1']), 'db-1');
    expect($detailRes->statusCode())->toBe(303);
    expect($detailRes->headers()['Location'] ?? null)->toBe('/login');

    $activityRes = $activity->index(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/activity']));
    expect($activityRes->statusCode())->toBe(303);
    expect($activityRes->headers()['Location'] ?? null)->toBe('/login');

    $membersRes = $members->index(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/members']));
    expect($membersRes->statusCode())->toBe(303);
    expect($membersRes->headers()['Location'] ?? null)->toBe('/login');
});
