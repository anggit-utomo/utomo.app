<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Billing\Contract\Founding50AllocatorInterface;
use App\Identity\Contract\AuthServiceInterface;
use App\Tenancy\Contract\TenantMembershipServiceInterface;
use App\Tenancy\Contract\TenantServiceInterface;
use App\Tenancy\Enum\MembershipRole;
use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use DateTimeImmutable;
use Marko\Core\Exceptions\MarkoException;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Inertia\Inertia;
use Marko\RateLimiter\Attributes\RateLimit;
use Marko\RateLimiter\Middleware\RateLimitMiddleware;
use Marko\Routing\Attributes\FromBody;
use Marko\Routing\Attributes\FromQuery;
use Marko\Routing\Attributes\Get;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Attributes\Post;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Routing\RedirectorInterface;
use Marko\Routing\UrlGeneratorInterface;
use Marko\Session\Contracts\SessionInterface;
use SortDirection;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class MembersController
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly Founding50AllocatorInterface $founding50,
        private readonly TenantMembershipServiceInterface $membershipService,
        private readonly TenantServiceInterface $tenantService,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly UiViewModelBuilderInterface $viewModels,
        private readonly UrlGeneratorInterface $urls,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/members', name: 'members.index')]
    public function index(Request $request): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        $allocation = $this->founding50->findForPrincipal($principalId);

        $members = [];
        $membersError = null;
        $invitations = [];
        $currentRole = 'member';

        if ($tenantId !== null) {
            try {
                $members = $this->membershipService->listMembers($principalId, $tenantId);
            } catch (MarkoException $exception) {
                $members = [];
                $membersError = $exception->getMessage();
            }

            foreach ($members as $member) {
                if (($member['principal_id'] ?? '') === $principalId) {
                    $currentRole = (string) ($member['role'] ?? 'member');
                    break;
                }
            }

            $rawInvitations = $this->queryBuilder->create()
                ->table('tenant_invitations')
                ->select('id', 'invited_email', 'role', 'expires_at', 'accepted_at', 'revoked_at')
                ->where('tenant_id', '=', $tenantId)
                ->orderBy('expires_at', SortDirection::Descending)
                ->get();

            $now = new DateTimeImmutable();
            foreach ($rawInvitations as $inv) {
                if (($inv['accepted_at'] ?? null) !== null || ($inv['revoked_at'] ?? null) !== null) {
                    continue;
                }
                $expiresAt = new DateTimeImmutable((string) $inv['expires_at']);
                $invitations[] = [
                    'id' => (string) $inv['id'],
                    'invited_email' => (string) $inv['invited_email'],
                    'role' => (string) $inv['role'],
                    'expires_at' => (string) $inv['expires_at'],
                    'status' => $expiresAt < $now ? 'expired' : 'pending',
                ];
            }
        }

        $baseProps = $this->viewModels->dashboardProps($allocation, [], []);

        return $this->inertia->render($request, 'Members/Index', [
            'founding50' => $baseProps['founding50'],
            'members' => $members,
            'membersError' => $membersError,
            'invitations' => $invitations,
            'currentPrincipalId' => $principalId,
            'currentRole' => $currentRole,
        ]);
    }

    #[Post('/members/invitations', name: 'members.invitations.store')]
    #[RateLimit(maxAttempts: 10, decaySeconds: 60, name: 'members.invite')]
    public function invite(
        #[FromBody] string $email,
        #[FromBody] string $role = 'member',
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        $trimmedEmail = trim($email);
        if ($trimmedEmail === '' || filter_var($trimmedEmail, FILTER_VALIDATE_EMAIL) === false) {
            return Response::json(['error' => 'Enter a valid email address.'], 422);
        }

        $parsedRole = match (strtolower(trim($role))) {
            'admin' => MembershipRole::Admin,
            'member' => MembershipRole::Member,
            default => null,
        };

        if ($parsedRole === null) {
            return Response::json(['error' => 'Invitations can only assign admin or member roles.'], 422);
        }

        try {
            $result = $this->membershipService->inviteMember($principalId, $tenantId, $trimmedEmail, $parsedRole);
        } catch (MarkoException $exception) {
            $status = $this->mapTenancyStatus($exception->getMessage());

            return Response::json(['error' => $exception->getMessage()], $status);
        }

        return Response::json([
            'invitationId' => $result['invitation_id'],
            'role' => $result['role'],
            'expiresAt' => $result['expires_at'],
            'acceptPath' => $this->urls->route('invitations.accept.show') . '?token=' . urlencode($result['raw_token']),
        ], 201);
    }

    #[Post('/members/invitations/{id}/revoke', name: 'members.invitations.revoke')]
    #[RateLimit(maxAttempts: 20, decaySeconds: 60, name: 'members.invite_revoke')]
    public function revokeInvitation(string $id): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        try {
            $this->membershipService->revokeInvitation($principalId, $tenantId, $id);
        } catch (MarkoException $exception) {
            return Response::json(['error' => $exception->getMessage()], $this->mapTenancyStatus($exception->getMessage()));
        }

        return Response::json(['revoked' => true, 'invitationId' => $id]);
    }

    #[Post('/members/{principalId}/role', name: 'members.role.update')]
    #[RateLimit(maxAttempts: 20, decaySeconds: 60, name: 'members.role_update')]
    public function updateRole(
        string $principalId,
        #[FromBody] string $role,
    ): Response {
        $actorId = $this->resolvePrincipalId();
        if ($actorId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($actorId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        $parsedRole = match (strtolower(trim($role))) {
            'admin' => MembershipRole::Admin,
            'member' => MembershipRole::Member,
            default => null,
        };

        if ($parsedRole === null) {
            return Response::json(['error' => 'Role must be admin or member.'], 422);
        }

        try {
            $this->membershipService->updateMemberRole($actorId, $tenantId, $principalId, $parsedRole);
        } catch (MarkoException $exception) {
            return Response::json(['error' => $exception->getMessage()], $this->mapTenancyStatus($exception->getMessage()));
        }

        return Response::json(['updated' => true, 'principalId' => $principalId, 'role' => $parsedRole->value]);
    }

    #[Post('/members/{principalId}/remove', name: 'members.remove')]
    #[RateLimit(maxAttempts: 20, decaySeconds: 60, name: 'members.remove')]
    public function remove(string $principalId): Response
    {
        $actorId = $this->resolvePrincipalId();
        if ($actorId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($actorId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        try {
            $this->tenantService->removeMember($actorId, $tenantId, $principalId);
        } catch (MarkoException $exception) {
            return Response::json(['error' => $exception->getMessage()], $this->mapTenancyStatus($exception->getMessage()));
        }

        return Response::json(['removed' => true, 'principalId' => $principalId]);
    }

    #[Get('/invitations/accept', name: 'invitations.accept.show')]
    public function showAcceptInvitation(
        Request $request,
        #[FromQuery] string $token = '',
    ): Response {
        $principalId = $this->resolvePrincipalId();

        return $this->inertia->render($request, 'Members/AcceptInvitation', [
            'token' => $token,
            'authenticated' => $principalId !== null,
            'accepted' => false,
            'error' => $token === '' ? 'Invitation token is missing.' : null,
            'role' => null,
        ]);
    }

    #[Post('/invitations/accept', name: 'invitations.accept.store')]
    #[RateLimit(maxAttempts: 10, decaySeconds: 60, name: 'members.invite_accept')]
    public function acceptInvitation(
        Request $request,
        #[FromBody] string $token,
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        try {
            $accepted = $this->membershipService->acceptInvitation(trim($token), $principalId);
        } catch (MarkoException $exception) {
            return $this->inertia->render($request, 'Members/AcceptInvitation', [
                'token' => $token,
                'authenticated' => true,
                'accepted' => false,
                'error' => $exception->getMessage(),
                'role' => null,
            ])->withStatus(422);
        }

        $this->session->set('tenant_id', $accepted['tenant_id']);

        return $this->inertia->render($request, 'Members/AcceptInvitation', [
            'token' => '',
            'authenticated' => true,
            'accepted' => true,
            'error' => null,
            'role' => $accepted['role'],
        ]);
    }

    private function mapTenancyStatus(string $message): int
    {
        $lower = strtolower($message);
        if (str_contains($lower, 'permission') || str_contains($lower, 'only ') || str_contains($lower, 'unauthorized') || str_contains($lower, 'denied')) {
            return 403;
        }
        if (str_contains($lower, 'not found')) {
            return 404;
        }

        return 422;
    }

    private function resolvePrincipalId(): ?string
    {
        $sessionId = $this->session->get('auth_session_id');
        if (!is_string($sessionId) || $sessionId === '') {
            return null;
        }

        return $this->auth->resolveActiveSession($sessionId);
    }

    private function resolveTenantId(string $principalId): ?string
    {
        $sessionTenant = $this->session->get('tenant_id');
        if (is_string($sessionTenant) && $sessionTenant !== '') {
            return $sessionTenant;
        }

        $membership = $this->queryBuilder->create()
            ->table('memberships')
            ->select('tenant_id')
            ->where('principal_id', '=', $principalId)
            ->first();

        return $membership === null ? null : (string) $membership['tenant_id'];
    }
}
