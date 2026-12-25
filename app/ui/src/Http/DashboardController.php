<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Audit\Contract\AuditLoggerInterface;
use App\Billing\Contract\Founding50AllocatorInterface;
use App\Billing\Exception\Founding50Exception;
use App\Capacity\Exception\AdmissionDeniedException;
use App\Identity\Contract\AuthServiceInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Exception\ProvisioningException;
use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use DateTimeImmutable;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Inertia\Inertia;
use Marko\RateLimiter\Attributes\RateLimit;
use Marko\RateLimiter\Middleware\RateLimitMiddleware;
use Marko\Routing\Attributes\FromBody;
use Marko\Routing\Attributes\Get;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Attributes\Post;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Routing\RedirectorInterface;
use Marko\Session\Contracts\SessionInterface;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class DashboardController
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly Founding50AllocatorInterface $founding50,
        private readonly ProvisioningCoordinatorInterface $provisioning,
        private readonly CredentialLifecycleServiceInterface $credentials,
        private readonly AuditLoggerInterface $audit,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly UiViewModelBuilderInterface $viewModels,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/', name: 'dashboard')]
    public function index(Request $request): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        $allocation = $this->founding50->findForPrincipal($principalId);

        $databases = $tenantId === null
            ? []
            : $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'logical_name', 'generation', 'status', 'activated_at', 'created_at')
                ->where('tenant_id', '=', $tenantId)
                ->get();

        $auditEvents = $tenantId === null
            ? []
            : $this->audit->listForTenant($tenantId, $principalId);

        $principal = $this->queryBuilder->create()
            ->table('principals')
            ->select('email_verified_at')
            ->where('id', '=', $principalId)
            ->first();
        $emailVerified = ($principal['email_verified_at'] ?? null) !== null;

        $props = $this->viewModels->dashboardProps($allocation, $databases, $auditEvents);
        $props['emailVerified'] = $emailVerified;

        return $this->inertia->render($request, 'Dashboard', $props);
    }

    #[Post('/founding50/claim', name: 'founding50.claim')]
    public function claimFounding50(): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        try {
            $claim = $this->founding50->claim(self::uuidV4(), $principalId, $tenantId, new DateTimeImmutable());
        } catch (Founding50Exception $exception) {
            return Response::json(['error' => $exception->getMessage()], 422);
        }

        return Response::json($claim, 201);
    }

    #[Post('/databases', name: 'databases.store')]
    #[RateLimit(maxAttempts: 5, decaySeconds: 60, name: 'database.provision')]
    public function provisionDatabase(
        Request $request,
        #[FromBody] string $logicalName,
        #[FromBody] ?string $projectId = null,
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        $resolvedProjectId = $projectId ?? $this->resolveDefaultProjectId($tenantId);
        if ($resolvedProjectId === null) {
            return Response::json(['error' => 'No project found for tenant.'], 404);
        }

        $idempotencyKey = (string) ($request->header('Idempotency-Key') ?? '');

        try {
            $accepted = $this->provisioning->acceptProvisionRequest(
                $tenantId,
                $resolvedProjectId,
                $principalId,
                $logicalName,
                $idempotencyKey,
            );
        } catch (ProvisioningException $exception) {
            return Response::json(['error' => $exception->getMessage()], $exception->httpStatus);
        } catch (AdmissionDeniedException $exception) {
            return Response::json(['error' => $exception->getMessage()], 503);
        }

        return Response::json($accepted, 202);
    }

    #[Post('/databases/{id}/rotate', name: 'databases.rotate')]
    public function rotateCredential(
        string $id,
        #[FromBody] int $generation = 1,
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        try {
            $rotated = $this->credentials->rotate($tenantId, $principalId, $id, $generation);
        } catch (ProvisioningException $exception) {
            return Response::json(['error' => $exception->getMessage()], $exception->httpStatus);
        }

        $payload = $this->viewModels->oneTimeCredentialPayload($id, $rotated['version'], $rotated['one_time_password']);

        return Response::json([
            ...$payload,
            'terminatedSessions' => $rotated['terminated_sessions'],
            'activeSessionsAfter' => $rotated['active_sessions_after'],
            'revocationVerified' => $rotated['revocation_verified'],
        ]);
    }

    #[Post('/databases/{id}/revoke', name: 'databases.revoke')]
    public function revokeCredential(
        string $id,
        #[FromBody] int $generation = 1,
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        try {
            $revoked = $this->credentials->revoke($tenantId, $principalId, $id, $generation);
        } catch (ProvisioningException $exception) {
            return Response::json(['error' => $exception->getMessage()], $exception->httpStatus);
        }

        return Response::json($revoked);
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

    private function resolveDefaultProjectId(string $tenantId): ?string
    {
        $project = $this->queryBuilder->create()
            ->table('projects')
            ->select('id')
            ->where('tenant_id', '=', $tenantId)
            ->first();

        return $project === null ? null : (string) $project['id'];
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
