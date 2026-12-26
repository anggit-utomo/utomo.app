<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Audit\Contract\AuditLoggerInterface;
use App\Billing\Contract\Founding50AllocatorInterface;
use App\Billing\Exception\Founding50Exception;
use App\Capacity\Contract\AdmissionGateInterface;
use App\Capacity\Exception\AdmissionDeniedException;
use App\Identity\Contract\AuthServiceInterface;
use App\Provisioning\Contract\ActivationObserverInterface;
use App\Provisioning\Contract\CredentialLifecycleServiceInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Exception\ProvisioningException;
use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Http\Middleware\CsrfMiddleware;
use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use DateTimeImmutable;
use Marko\Cache\Contracts\CacheInterface;
use Marko\Config\ConfigRepositoryInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Encryption\Contracts\EncryptorInterface;
use Marko\Encryption\Exceptions\DecryptionException;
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
use PDO;
use SortDirection;
use Throwable;

#[Middleware(SecurityHeadersMiddleware::class, CsrfMiddleware::class, RateLimitMiddleware::class)]
class DashboardController
{
    public function __construct(
        private readonly AuthServiceInterface $auth,
        private readonly Founding50AllocatorInterface $founding50,
        private readonly ProvisioningCoordinatorInterface $provisioning,
        private readonly CredentialLifecycleServiceInterface $credentials,
        private readonly ActivationObserverInterface $activationObserver,
        private readonly AuditLoggerInterface $audit,
        private readonly AdmissionGateInterface $admissionGate,
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly UiViewModelBuilderInterface $viewModels,
        private readonly ConfigRepositoryInterface $config,
        private readonly CacheInterface $cache,
        private readonly EncryptorInterface $encryptor,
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

        $memberCount = $tenantId === null
            ? 0
            : count(
                $this->queryBuilder->create()
                    ->table('memberships')
                    ->select('principal_id')
                    ->where('tenant_id', '=', $tenantId)
                    ->get(),
            );

        $principal = $this->queryBuilder->create()
            ->table('principals')
            ->select('email_verified_at')
            ->where('id', '=', $principalId)
            ->first();
        $emailVerified = ($principal['email_verified_at'] ?? null) !== null;

        $props = $this->viewModels->dashboardProps($allocation, $databases, []);
        $props['emailVerified'] = $emailVerified;
        $props['admissionPaused'] = $this->isAdmissionPaused();
        $activeDatabases = array_filter($databases, static fn (array $db): bool => ($db['status'] ?? '') !== 'deleted');
        $props['summary'] = [
            'databasesTotal' => count($activeDatabases),
            'databasesReady' => count(array_filter($activeDatabases, static fn (array $db): bool => ($db['status'] ?? '') === 'ready')),
            'databasesActivated' => count(array_filter($activeDatabases, static fn (array $db): bool => ($db['activated_at'] ?? null) !== null)),
            'membersTotal' => $memberCount,
        ];

        return $this->inertia->render($request, 'Dashboard', $props);
    }

    #[Get('/databases', name: 'databases.index')]
    public function databases(Request $request): Response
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
                ->orderBy('created_at', SortDirection::Descending)
                ->get();

        $props = $this->viewModels->dashboardProps($allocation, $databases, []);
        $props['admissionPaused'] = $this->isAdmissionPaused();

        return $this->inertia->render($request, 'Databases/Index', $props);
    }

    #[Get('/databases/{id}', name: 'databases.show')]
    public function showDatabase(Request $request, string $id): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return $this->redirector->toRoute('login');
        }

        $tenantId = $this->resolveTenantId($principalId);
        $allocation = $this->founding50->findForPrincipal($principalId);

        $row = $tenantId === null
            ? null
            : $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'logical_name', 'db_name', 'role_name', 'generation', 'status', 'activated_at', 'created_at')
                ->where('id', '=', $id)
                ->where('tenant_id', '=', $tenantId)
                ->first();

        if ($row === null) {
            $baseProps = $this->viewModels->dashboardProps($allocation, [], []);

            return $this->inertia->render($request, 'Databases/Show', [
                'founding50' => $baseProps['founding50'],
                'database' => null,
                'connection' => null,
                'auditEvents' => [],
            ])->withStatus(404);
        }

        $row = $this->refreshActivationIfNeeded($row, $tenantId);

        $scopedEvents = $this->queryBuilder->create()
            ->table('audit_events')
            ->select('id', 'action', 'target_type', 'target_id', 'outcome', 'created_at')
            ->where('tenant_id', '=', $tenantId)
            ->where('target_id', '=', $id)
            ->orderBy('created_at', SortDirection::Descending)
            ->limit(15)
            ->get();

        $baseProps = $this->viewModels->dashboardProps($allocation, [$row], $scopedEvents);

        return $this->inertia->render($request, 'Databases/Show', [
            'founding50' => $baseProps['founding50'],
            'database' => $baseProps['databases'][0] ?? null,
            'connection' => $this->buildConnectionInfo($row),
            'auditEvents' => $baseProps['auditEvents'],
        ]);
    }

    #[Get('/databases/{id}/status', name: 'databases.status')]
    public function databaseStatus(string $id): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        $row = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('id', 'logical_name', 'db_name', 'role_name', 'generation', 'status', 'activated_at')
            ->where('id', '=', $id)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        if ($row === null) {
            return Response::json(['error' => 'Database resource not found.'], 404);
        }

        $row = $this->refreshActivationIfNeeded($row, $tenantId);

        return Response::json([
            'id' => (string) $row['id'],
            'logical_name' => (string) $row['logical_name'],
            'generation' => (int) $row['generation'],
            'status' => (string) $row['status'],
            'activated' => ($row['activated_at'] ?? null) !== null,
            'connection' => $this->buildConnectionInfo($row),
        ]);
    }

    /**
     * Best-effort check of pg_stat_activity when a ready database is not yet marked activated.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function refreshActivationIfNeeded(array $row, string $tenantId): array
    {
        if (($row['status'] ?? null) !== 'ready' || ($row['activated_at'] ?? null) !== null) {
            return $row;
        }

        $dbName = (string) ($row['db_name'] ?? '');
        $roleName = (string) ($row['role_name'] ?? '');
        if ($dbName === '' || $roleName === '') {
            return $row;
        }

        try {
            $host = $this->config->getString('tenant_database.host');
            $port = $this->config->getInt('tenant_database.port');
            $adminDb = $this->config->getString('tenant_database.database');
            $adminUser = $this->config->getString('tenant_database.username');
            $adminPass = $this->config->getString('tenant_database.password');

            $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $adminDb);
            $pdo = new PDO($dsn, $adminUser, $adminPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 2,
            ]);

            $stmt = $pdo->prepare(
                'SELECT datname, usename, application_name FROM pg_stat_activity '
                . 'WHERE datname = :db_name AND usename = :role_name AND pid <> pg_backend_pid()'
            );
            $stmt->execute([
                'db_name' => $dbName,
                'role_name' => $roleName,
            ]);

            /** @var list<array{datname?: string|null, usename?: string|null, application_name?: string|null}> $sessions */
            $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($sessions === [] || $this->activationObserver->pollActiveSessions($sessions) === 0) {
                return $row;
            }

            $fresh = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'logical_name', 'db_name', 'role_name', 'generation', 'status', 'activated_at', 'created_at')
                ->where('id', '=', (string) $row['id'])
                ->where('tenant_id', '=', $tenantId)
                ->first();

            return $fresh ?? $row;
        } catch (Throwable) {
            return $row;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array{host: string, port: int, database: string, role: string, sslMode: string, maskedUri: string}
     */
    private function buildConnectionInfo(array $row): array
    {
        $host = $this->config->getString('tenant_database.public_host');
        $port = $this->config->getInt('tenant_database.public_port');
        $sslMode = $this->config->getString('tenant_database.public_sslmode');
        $dbName = (string) ($row['db_name'] ?? $row['logical_name'] ?? '');
        $roleName = (string) ($row['role_name'] ?? '');

        return [
            'host' => $host,
            'port' => $port,
            'database' => $dbName,
            'role' => $roleName,
            'sslMode' => $sslMode,
            'maskedUri' => sprintf('postgresql://%s:***@%s:%d/%s?sslmode=%s', $roleName, $host, $port, $dbName, $sslMode),
        ];
    }

    private function isAdmissionPaused(): bool
    {
        return $this->admissionGate->snapshot()['admission_paused'];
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

    #[Post('/databases/{id}/initial-credential', name: 'databases.initial-credential')]
    public function consumeInitialCredential(string $id): Response
    {
        $principalId = $this->resolvePrincipalId();
        if ($principalId === null) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        $tenantId = $this->resolveTenantId($principalId);
        if ($tenantId === null) {
            return Response::json(['error' => 'No tenant found for principal.'], 404);
        }

        $row = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('id', 'logical_name', 'db_name', 'role_name', 'generation', 'status')
            ->where('id', '=', $id)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        if ($row === null) {
            return Response::json(['error' => 'Database resource not found.'], 404);
        }

        $cacheKey = sprintf('initial_cred:%s:%s', $tenantId, $id);
        $ciphertext = $this->cache->get($cacheKey);
        if (!is_string($ciphertext) || $ciphertext === '') {
            return Response::json([
                'error' => 'Initial credential has expired or already been viewed. Use Rotate password to generate a new one.',
            ], 404);
        }

        // Consume strictly once.
        $this->cache->delete($cacheKey);

        $generation = (int) $row['generation'];
        $aad = sprintf('initial_cred:%s:%s:%d', $tenantId, $id, $generation);

        try {
            $password = $this->encryptor->decrypt($ciphertext, $aad);
        } catch (DecryptionException) {
            return Response::json(['error' => 'Unable to decrypt initial credential.'], 500);
        }

        $payload = $this->viewModels->oneTimeCredentialPayload($id, 1, $password);

        return Response::json([
            ...$payload,
            'logicalName' => (string) $row['logical_name'],
            'connection' => $this->buildConnectionInfo($row),
        ]);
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
        $row = $this->queryBuilder->create()
            ->table('database_resources')
            ->select('logical_name', 'db_name', 'role_name')
            ->where('id', '=', $id)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        return Response::json([
            ...$payload,
            'logicalName' => $row === null ? null : (string) $row['logical_name'],
            'connection' => $row === null ? null : $this->buildConnectionInfo($row),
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
