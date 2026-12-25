<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Identity\Contract\AuthServiceInterface;
use App\Lifecycle\Contract\DatabaseLifecycleServiceInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use Marko\Core\Exceptions\MarkoException;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Routing\Attributes\FromBody;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Attributes\Post;
use Marko\Routing\Http\Response;
use Marko\Session\Contracts\SessionInterface;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class)]
class LifecycleController
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly DatabaseLifecycleServiceInterface $lifecycle,
        private readonly SessionInterface $session,
    ) {}

    #[Post('/databases/{id}/suspend', name: 'databases.suspend')]
    public function suspend(string $id, #[FromBody] int $generation): Response
    {
        return $this->runLifecycle($id, fn (string $tenantId, string $principalId): array => $this->lifecycle->suspend(
            $tenantId,
            $principalId,
            $id,
            $generation,
        ));
    }

    #[Post('/databases/{id}/resume', name: 'databases.resume')]
    public function resume(string $id, #[FromBody] int $generation): Response
    {
        return $this->runLifecycle($id, fn (string $tenantId, string $principalId): array => $this->lifecycle->resume(
            $tenantId,
            $principalId,
            $id,
            $generation,
        ));
    }

    #[Post('/databases/{id}/delete', name: 'databases.delete')]
    public function delete(string $id, #[FromBody] int $generation): Response
    {
        return $this->runLifecycle($id, fn (string $tenantId, string $principalId): array => $this->lifecycle->delete(
            $tenantId,
            $principalId,
            $id,
            $generation,
        ));
    }

    /**
     * @param callable(string $tenantId, string $principalId): array<string, mixed> $operation
     */
    private function runLifecycle(string $resourceId, callable $operation): Response
    {
        $token = $this->session->get(AuthController::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $principal = $this->auth->resolveSession($token);
        if ($principal === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $membership = $this->queryBuilder->create()
            ->table('memberships')
            ->select('tenant_id')
            ->where('principal_id', '=', $principal['principal_id'])
            ->first();

        if ($membership === null) {
            return Response::json(['error' => 'No tenant membership found.'], 404);
        }

        $tenantId = (string) $membership['tenant_id'];

        $resource = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('id')
            ->where('id', '=', $resourceId)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        if ($resource === null) {
            return Response::json(['error' => 'Database resource not found.'], 404);
        }

        try {
            return Response::json($operation($tenantId, $principal['principal_id']));
        } catch (MarkoException $exception) {
            return Response::json(['error' => $exception->getMessage()], 422);
        }
    }
}
