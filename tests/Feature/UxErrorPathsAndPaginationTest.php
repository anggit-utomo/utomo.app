<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Ui\Http\ActivityController;
use App\Ui\Http\AuthController;
use App\Ui\Http\DashboardController;
use App\Ui\Http\MembersController;
use Marko\Core\Application;
use Marko\Routing\Http\Request;
use Marko\Session\Contracts\SessionInterface;

function t07UuidV4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * @return array{Application, SessionInterface}
 */
function bootTicket07App(): array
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

it('returns 401 for unauthenticated verification resend and membership mutation endpoints', function (): void {
    [$app] = bootTicket07App();

    /** @var AuthController $auth */
    $auth = $app->container->get(AuthController::class);
    /** @var MembersController $members */
    $members = $app->container->get(MembersController::class);

    expect($auth->resendVerification()->statusCode())->toBe(401);
    expect($members->invite('dev@example.com', 'member')->statusCode())->toBe(401);
    expect($members->revokeInvitation('inv-missing')->statusCode())->toBe(401);
    expect($members->updateRole('p-missing', 'admin')->statusCode())->toBe(401);
    expect($members->remove('p-missing')->statusCode())->toBe(401);
});

it('returns 422 on invalid invite email, disallowed owner role assignment, and invalid invitation token', function (): void {
    [$app, $session] = bootTicket07App();

    /** @var SignupServiceInterface $signup */
    $signup = $app->container->get(SignupServiceInterface::class);
    $email = 't07-' . bin2hex(random_bytes(5)) . '@utomo.app';
    $created = $signup->signup($email, 'SecurePassphrase123!', 'T07 Workspace');

    $session->set('auth_session_id', $created['session_id']);
    $session->set('principal_id', $created['principal_id']);
    $session->set('tenant_id', $created['tenant_id']);

    /** @var MembersController $members */
    $members = $app->container->get(MembersController::class);

    expect($members->invite('not-an-email', 'member')->statusCode())->toBe(422);
    expect($members->invite('valid@utomo.app', 'owner')->statusCode())->toBe(422);
    expect($members->updateRole($created['principal_id'], 'owner')->statusCode())->toBe(422);

    $acceptReq = new Request(
        server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/invitations/accept', 'HTTP_X_INERTIA' => 'true'],
    );
    $acceptRes = $members->acceptInvitation($acceptReq, 'invalid-invite-token');
    expect($acceptRes->statusCode())->toBe(422);
    $payload = json_decode($acceptRes->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($payload['component'])->toBe('Members/AcceptInvitation');
    expect($payload['props']['accepted'])->toBeFalse();
    expect($payload['props']['error'])->toBeString()->not->toBe('');
});

it('returns 404 Inertia page for missing database detail and paginates activity server-side', function (): void {
    [$app, $session] = bootTicket07App();

    /** @var SignupServiceInterface $signup */
    $signup = $app->container->get(SignupServiceInterface::class);
    /** @var AuditLoggerInterface $audit */
    $audit = $app->container->get(AuditLoggerInterface::class);

    $email = 't07-act-' . bin2hex(random_bytes(5)) . '@utomo.app';
    $created = $signup->signup($email, 'SecurePassphrase123!', 'T07 Activity');

    $session->set('auth_session_id', $created['session_id']);
    $session->set('principal_id', $created['principal_id']);
    $session->set('tenant_id', $created['tenant_id']);

    // 404 on unknown database id
    /** @var DashboardController $dashboard */
    $dashboard = $app->container->get(DashboardController::class);
    $detailReq = new Request(
        server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/databases/does-not-exist', 'HTTP_X_INERTIA' => 'true'],
    );
    $detailRes = $dashboard->showDatabase($detailReq, 'does-not-exist');
    expect($detailRes->statusCode())->toBe(404);
    $detailPayload = json_decode($detailRes->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($detailPayload['component'])->toBe('Databases/Show');
    expect($detailPayload['props']['database'])->toBeNull();

    // Seed 28 audit events (18 succeeded, 10 denied) and verify SQL pagination (25/page) + outcome filter
    for ($i = 0; $i < 18; $i++) {
        $audit->record(
            id: t07UuidV4(),
            tenantId: $created['tenant_id'],
            principalId: $created['principal_id'],
            action: 't07.succeeded_event',
            targetType: 'database_resource',
            targetId: null,
            targetGeneration: null,
            outcome: 'succeeded',
        );
    }
    for ($i = 0; $i < 10; $i++) {
        $audit->record(
            id: t07UuidV4(),
            tenantId: $created['tenant_id'],
            principalId: $created['principal_id'],
            action: 't07.denied_event',
            targetType: 'database_resource',
            targetId: null,
            targetGeneration: null,
            outcome: 'denied',
        );
    }

    /** @var ActivityController $activity */
    $activity = $app->container->get(ActivityController::class);
    $page1Res = $activity->index(
        new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/activity', 'HTTP_X_INERTIA' => 'true']),
        outcome: '',
        action: 't07.',
        page: 1,
    );
    expect($page1Res->statusCode())->toBe(200);
    $page1 = json_decode($page1Res->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($page1['component'])->toBe('Activity/Index');
    expect($page1['props']['pagination']['perPage'])->toBe(25);
    expect($page1['props']['pagination']['total'])->toBe(28);
    expect($page1['props']['pagination']['lastPage'])->toBe(2);
    expect(count($page1['props']['auditEvents']))->toBe(25);

    $deniedRes = $activity->index(
        new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/activity?outcome=denied&action=t07.', 'HTTP_X_INERTIA' => 'true']),
        outcome: 'denied',
        action: 't07.',
        page: 1,
    );
    $denied = json_decode($deniedRes->body(), true, 512, JSON_THROW_ON_ERROR);
    expect($denied['props']['pagination']['total'])->toBe(10);
    expect(count($denied['props']['auditEvents']))->toBe(10);
});

it('resolves Studio and Lifecycle sessions via resolveActiveSession without calling undefined resolveSession', function (): void {
    [$app, $session] = bootTicket07App();

    $signup = $app->container->get(SignupServiceInterface::class);
    $created = $signup->signup('studio-sess-' . bin2hex(random_bytes(5)) . '@utomo.app', 'SecurePassphrase123!', 'Studio Sess');
    $session->set('auth_session_id', $created['session_id']);
    $session->set('principal_id', $created['principal_id']);
    $session->set('tenant_id', $created['tenant_id']);

    $studio = $app->container->get(App\Ui\Http\StudioController::class);
    $studioRes = $studio->index(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/databases/missing/studio']), 'missing');
    expect($studioRes->statusCode())->toBe(404);

    $lifecycle = $app->container->get(App\Ui\Http\LifecycleController::class);
    $lifeRes = $lifecycle->suspend('missing', 1);
    expect($lifeRes->statusCode())->toBe(404);
});
