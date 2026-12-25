<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Billing\Contract\Founding50AllocatorInterface;
use App\Identity\Contract\AuthServiceInterface;
use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Inertia\Inertia;
use Marko\RateLimiter\Middleware\RateLimitMiddleware;
use Marko\Routing\Attributes\FromQuery;
use Marko\Routing\Attributes\Get;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Routing\RedirectorInterface;
use Marko\Session\Contracts\SessionInterface;
use SortDirection;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class ActivityController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly Founding50AllocatorInterface $founding50,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly UiViewModelBuilderInterface $viewModels,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/activity', name: 'activity.index')]
    public function index(
        Request $request,
        #[FromQuery] string $outcome = '',
        #[FromQuery] string $action = '',
        #[FromQuery] int $page = 1,
    ): Response {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        $allocation = $this->founding50->findForPrincipal($principalId);

        $outcomeFilter = strtolower(trim($outcome));
        $actionFilter = trim($action);

        $pageItems = [];
        $total = 0;
        $lastPage = 1;
        $currentPage = 1;

        if ($tenantId !== null) {
            $countQuery = $this->queryBuilder->create()
                ->table('audit_events')
                ->where('tenant_id', '=', $tenantId);

            if ($outcomeFilter !== '' && $outcomeFilter !== 'all') {
                $countQuery->where('outcome', '=', $outcomeFilter);
            }
            if ($actionFilter !== '') {
                $countQuery->where('action', 'LIKE', '%' . strtolower($actionFilter) . '%');
            }

            $total = $countQuery->count();
            $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
            $currentPage = max(1, min($page, $lastPage));
            $offset = ($currentPage - 1) * self::PER_PAGE;

            $itemsQuery = $this->queryBuilder->create()
                ->table('audit_events')
                ->select('id', 'action', 'target_type', 'target_id', 'outcome', 'created_at')
                ->where('tenant_id', '=', $tenantId);

            if ($outcomeFilter !== '' && $outcomeFilter !== 'all') {
                $itemsQuery->where('outcome', '=', $outcomeFilter);
            }
            if ($actionFilter !== '') {
                $itemsQuery->where('action', 'LIKE', '%' . strtolower($actionFilter) . '%');
            }

            $pageItems = $itemsQuery
                ->orderBy('created_at', SortDirection::Descending)
                ->limit(self::PER_PAGE)
                ->offset($offset)
                ->get();
        }

        $baseProps = $this->viewModels->dashboardProps($allocation, [], $pageItems);

        return $this->inertia->render($request, 'Activity/Index', [
            'founding50' => $baseProps['founding50'],
            'auditEvents' => $baseProps['auditEvents'],
            'filters' => [
                'outcome' => $outcomeFilter === '' ? 'all' : $outcomeFilter,
                'action' => $actionFilter,
            ],
            'pagination' => [
                'currentPage' => $currentPage,
                'lastPage' => $lastPage,
                'perPage' => self::PER_PAGE,
                'total' => $total,
            ],
        ]);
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
