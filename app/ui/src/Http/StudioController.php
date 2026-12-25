<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Identity\Contract\AuthServiceInterface;
use App\Provisioning\Contract\StudioLimitsResolverInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\StudioData\Contract\DataBrowserInterface;
use App\StudioExplorer\Contract\SchemaExplorerInterface;
use App\StudioInsights\Contract\InsightsReaderInterface;
use App\StudioSchema\Contract\SchemaManagerInterface;
use App\StudioSql\Contract\SqlWorkspaceInterface;
use App\StudioSql\Enum\SqlExecutionMode;
use App\Ui\Enum\TruthfulStatusBadge;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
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
use Marko\Session\Contracts\SessionInterface;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class StudioController
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly StudioLimitsResolverInterface $limitsResolver,
        private readonly SchemaExplorerInterface $explorer,
        private readonly SchemaManagerInterface $schemaManager,
        private readonly DataBrowserInterface $dataBrowser,
        private readonly SqlWorkspaceInterface $sqlWorkspace,
        private readonly InsightsReaderInterface $insights,
        private readonly Inertia $inertia,
        private readonly SessionInterface $session,
        private readonly RedirectorInterface $redirector,
    ) {}

    #[Get('/databases/{id}/studio', name: 'databases.studio')]
    public function index(Request $request, string $id): Response
    {
        $ctx = $this->resolveContext($id);
        if ($ctx === null) {
            return $this->redirector->toRoute('login');
        }
        if (isset($ctx['error'])) {
            return Response::json(['error' => $ctx['error']], 404);
        }
        if ($ctx['status'] !== DatabaseResourceStatus::Ready->value) {
            return Response::json([
                'error' => sprintf('Database Studio is unavailable while resource status is "%s".', $ctx['status']),
            ], 409);
        }

        $limits = $this->limitsResolver->resolveForTenant($ctx['tenant_id']);
        $badge = TruthfulStatusBadge::fromDomainStatus($ctx['status']);

        return $this->inertia->render($request, 'Studio', [
            'database' => [
                'id' => $ctx['resource_id'],
                'logical_name' => $ctx['logical_name'],
                'generation' => $ctx['generation'],
                'status' => $ctx['status'],
                'badge' => $badge->toMeta(),
            ],
            'limits' => $limits->toArray(),
        ]);
    }

    #[Get('/databases/{id}/studio/explorer/schemas', name: 'studio.explorer.schemas')]
    public function schemas(string $id): Response
    {
        return $this->executeScoped($id, fn (array $ctx): array => [
            'schemas' => $this->explorer->listSchemas($ctx['tenant_id'], $ctx['principal_id'], $ctx['resource_id'], $ctx['generation']),
        ]);
    }

    #[Get('/databases/{id}/studio/explorer/objects', name: 'studio.explorer.objects')]
    public function objects(string $id, #[FromQuery] string $schema = 'public'): Response
    {
        return $this->executeScoped($id, fn (array $ctx): array => [
            'objects' => $this->explorer->listObjects($ctx['tenant_id'], $ctx['principal_id'], $ctx['resource_id'], $ctx['generation'], $schema),
        ]);
    }

    #[Get('/databases/{id}/studio/explorer/describe', name: 'studio.explorer.describe')]
    public function describe(string $id, #[FromQuery] string $schema, #[FromQuery] string $table): Response
    {
        return $this->executeScoped($id, fn (array $ctx): array => $this->explorer->describeTable(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
        ));
    }

    #[Get('/databases/{id}/studio/schema/preview-drop', name: 'studio.schema.preview_drop')]
    public function previewDrop(string $id, #[FromQuery] string $schema, #[FromQuery] string $table): Response
    {
        return $this->executeScoped($id, fn (array $ctx): array => $this->schemaManager->previewDropTable(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
        ));
    }

    #[Post('/databases/{id}/studio/schema/drop', name: 'studio.schema.drop')]
    public function dropTable(
        string $id,
        #[FromBody] string $schema,
        #[FromBody] string $table,
        #[FromBody] bool $cascade = false,
        #[FromBody] bool $confirmedCascade = false,
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->schemaManager->dropTable(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
            $cascade,
            $confirmedCascade,
        ));
    }

    #[Get('/databases/{id}/studio/data/rows', name: 'studio.data.rows')]
    public function rows(
        string $id,
        #[FromQuery] string $schema,
        #[FromQuery] string $table,
        #[FromQuery] int $limit = 50,
        #[FromQuery] int $offset = 0,
        #[FromQuery] ?string $orderBy = null,
        #[FromQuery] string $direction = 'asc',
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->dataBrowser->browseRows(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
            $limit,
            $offset,
            $orderBy,
            $direction,
        ));
    }

    /**
     * @param array<string, mixed> $values
     */
    #[Post('/databases/{id}/studio/data/insert', name: 'studio.data.insert')]
    public function insertRow(
        string $id,
        #[FromBody] string $schema,
        #[FromBody] string $table,
        #[FromBody] array $values,
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->dataBrowser->insertRow(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
            $values,
        ));
    }

    /**
     * @param array<string, mixed> $keyValues
     * @param array<string, mixed> $changes
     */
    #[Post('/databases/{id}/studio/data/update', name: 'studio.data.update')]
    public function updateRow(
        string $id,
        #[FromBody] string $schema,
        #[FromBody] string $table,
        #[FromBody] array $keyValues,
        #[FromBody] array $changes,
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->dataBrowser->updateRow(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
            $keyValues,
            $changes,
        ));
    }

    /**
     * @param array<string, mixed> $keyValues
     */
    #[Post('/databases/{id}/studio/data/delete', name: 'studio.data.delete')]
    public function deleteRow(
        string $id,
        #[FromBody] string $schema,
        #[FromBody] string $table,
        #[FromBody] array $keyValues,
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->dataBrowser->deleteRow(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $schema,
            $table,
            $keyValues,
        ));
    }

    #[Post('/databases/{id}/studio/sql/execute', name: 'studio.sql.execute')]
    #[RateLimit(maxAttempts: 30, decaySeconds: 60, name: 'studio.sql.execute')]
    public function executeSql(
        string $id,
        #[FromBody] string $sql,
        #[FromBody] SqlExecutionMode $mode = SqlExecutionMode::ReadOnly,
    ): Response {
        return $this->executeScoped($id, fn (array $ctx): array => $this->sqlWorkspace->execute(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
            $sql,
            $mode,
        ));
    }

    #[Get('/databases/{id}/studio/insights', name: 'studio.insights')]
    public function insights(string $id): Response
    {
        return $this->executeScoped($id, fn (array $ctx): array => $this->insights->readInsights(
            $ctx['tenant_id'],
            $ctx['principal_id'],
            $ctx['resource_id'],
            $ctx['generation'],
        ));
    }

    /**
     * @param callable(array{principal_id: string, tenant_id: string, resource_id: string, logical_name: string, generation: int, status: string}): array<string, mixed> $operation
     */
    private function executeScoped(string $resourceId, callable $operation): Response
    {
        $ctx = $this->resolveContext($resourceId);
        if ($ctx === null || isset($ctx['error'])) {
            return Response::json(['error' => $ctx['error'] ?? 'Unauthenticated.'], $ctx === null ? 401 : 404);
        }
        if ($ctx['status'] !== DatabaseResourceStatus::Ready->value) {
            return Response::json([
                'error' => sprintf('Database Studio is unavailable while resource status is "%s".', $ctx['status']),
            ], 409);
        }

        try {
            return Response::json($operation($ctx));
        } catch (MarkoException $exception) {
            return Response::json(['error' => $exception->getMessage()], 422);
        }
    }

    /**
     * @return array{principal_id: string, tenant_id: string, resource_id: string, logical_name: string, generation: int, status: string}|array{error: string}|null
     */
    private function resolveContext(string $resourceId): ?array
    {
        $token = $this->session->get(AuthController::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            return null;
        }

        $principal = $this->auth->resolveSession($token);
        if ($principal === null) {
            return null;
        }

        $membership = $this->queryBuilder->create()
            ->table('memberships')
            ->select('tenant_id')
            ->where('principal_id', '=', $principal['principal_id'])
            ->first();

        if ($membership === null) {
            return ['error' => 'No tenant membership found.'];
        }

        $tenantId = (string) $membership['tenant_id'];

        $resource = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('id', 'logical_name', 'generation', 'status')
            ->where('id', '=', $resourceId)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        if ($resource === null) {
            return ['error' => 'Database resource not found.'];
        }

        return [
            'principal_id' => $principal['principal_id'],
            'tenant_id' => $tenantId,
            'resource_id' => (string) $resource['id'],
            'logical_name' => (string) $resource['logical_name'],
            'generation' => (int) $resource['generation'],
            'status' => (string) $resource['status'],
        ];
    }
}
