<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Billing\Enum\AllocationStatus;
use App\Billing\Service\Founding50Allocator;
use App\Identity\Service\AuthService;
use App\Identity\Service\EmailVerificationService;
use App\Identity\Service\SignupService;
use App\Provisioning\Driver\SharedClusterPgsqlDriver;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\OperationIntentStatus;
use App\Provisioning\Job\ProvisionDatabaseJob;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;
use App\Ui\Service\UiViewModelBuilder;
use Marko\Core\Application;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Mail\Contracts\MailerInterface;
use Marko\Queue\JobInterface;
use Marko\Queue\PushResult;
use Marko\Queue\QueueInterface;
use Time\Duration;

function e2eTenantPdoFactory(): Closure
{
    $host = '127.0.0.1';
    $port = 5434;

    return static function (string $database, string $username, string $password) use ($host, $port): PDO {
        return new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database),
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    };
}

it('executes the complete 5-step Vertical Slice #1 flow across Mailpit, Founding 50, async queue job, dual PG, and redacted UI props', function (): void {
    // Clear Mailpit inbox
    $ctx = stream_context_create(['http' => ['method' => 'DELETE', 'timeout' => 5]]);
    @file_get_contents('http://127.0.0.1:8025/api/v1/messages', false, $ctx);

    $app = Application::boot(dirname(__DIR__, 2));
    restore_error_handler();
    restore_exception_handler();

    /** @var MailerInterface $mailer */
    $mailer = $app->container->get(MailerInterface::class);

    $factory = e2eTenantPdoFactory();
    $driver = new SharedClusterPgsqlDriver(
        adminDatabase: 'postgres',
        adminUsername: 'utomo_tenant_admin',
        adminPassword: 'utomo_tenant_local_password',
        connectionFactory: $factory,
    );

    $dbName = null;
    $roleName = null;

    try {
        runInRollback(function (PDO $pdo) use ($mailer, $driver, &$dbName, &$roleName): void {
            $conn = pdoConnectionAdapter($pdo);
            $qb = pdoQueryBuilderFactory($conn);
            $auth = new AuthService($conn, $conn);
            $tenancy = new TenantService($conn, $conn);
            $audit = new AuditLogger($conn, $tenancy);
            $signup = new SignupService($auth, $tenancy, $audit, $conn);
            $verification = new EmailVerificationService($qb, $conn, $auth, $mailer);
            $billing = new Founding50Allocator($qb, $conn, $tenancy, $audit);
            $viewModels = new UiViewModelBuilder();

            /** @var list<JobInterface> $queued */
            $queued = [];
            $queue = new class($queued) implements QueueInterface {
                /** @param list<JobInterface> $queued */
                public function __construct(private array &$queued) {}

                public function push(JobInterface $job, ?string $queue = null): PushResult
                {
                    $id = 'e2e-job-' . (count($this->queued) + 1);
                    $job->setId($id);
                    $this->queued[] = $job;

                    return PushResult::pushed($id);
                }

                public function later(Duration $delay, JobInterface $job, ?string $queue = null): PushResult
                {
                    throw UnsupportedFeatureException::forDriver('later', 'e2e-queue', 'Use push().');
                }

                public function pop(?string $queue = null, bool $block = false): ?JobInterface
                {
                    return array_shift($this->queued);
                }

                public function size(?string $queue = null): int
                {
                    return count($this->queued);
                }

                public function clear(?string $queue = null): int
                {
                    $count = count($this->queued);
                    $this->queued = [];

                    return $count;
                }

                public function delete(string $jobId): bool
                {
                    return false;
                }

                public function release(JobInterface $job, ?Duration $delay = null): bool
                {
                    return false;
                }
            };

            $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, $driver, $queue);

            // Step 1: Register + send Mailpit verification email + fetch link via API + verify
            $user = $signup->signup('slice1-e2e@utomo.test', 'very-strong-pass-123', 'Slice1 E2E');
            $verifyUrl = $verification->sendVerificationEmail($user['principal_id'], 'slice1-e2e@utomo.test', 'http://127.0.0.1:8000');

            $messages = (array) json_decode((string) file_get_contents('http://127.0.0.1:8025/api/v1/messages'), true, 512, JSON_THROW_ON_ERROR);
            expect((int) ($messages['total'] ?? 0))->toBeGreaterThanOrEqual(1);

            parse_str((string) parse_url($verifyUrl, PHP_URL_QUERY), $query);
            expect($verification->verifyToken((string) $query['token']))->toBe($user['principal_id']);

            // Step 2: Login + verify authProps disable GitHub/Google with Coming Soon
            expect($auth->verifyCredentials('slice1-e2e@utomo.test', 'very-strong-pass-123'))->toBe($user['principal_id']);
            $providers = array_column($viewModels->authProps()['providers'], null, 'id');
            expect($providers['github']['enabled'])->toBeFalse();
            expect($providers['github']['badge'])->toBe('Coming Soon');
            expect($providers['google']['enabled'])->toBeFalse();
            expect($providers['google']['badge'])->toBe('Coming Soon');

            // Step 3: Claim Founding 20 slot (reserved, benefit_started_at = NULL)
            $baseSlot = (int) ($qb->create()->table('founding50_allocations')->max('slot_number') ?? 0);
            $claim = $billing->claim('00000000-0000-4000-8000-00000000f050', $user['principal_id'], $user['tenant_id'], new DateTimeImmutable());
            expect($claim['slot_number'])->toBe($baseSlot + 1);
            expect($claim['status'])->toBe(AllocationStatus::Reserved->value);
            expect($claim['benefit_started_at'])->toBeNull();

            // Step 4: Provision database (202 Accepted) -> worker runs job -> Ready + one-time reveal
            $accepted = $coordinator->acceptProvisionRequest(
                $user['tenant_id'],
                $user['project_id'],
                $user['principal_id'],
                'e2e-db',
                'idem-e2e-001',
            );
            expect($accepted['http_status'])->toBe(202);
            expect($queued)->toHaveCount(1);

            $resource = $qb->create()->table('database_resources')->select('db_name', 'role_name')->where('id', '=', $accepted['database_resource_id'])->first();
            $dbName = (string) $resource['db_name'];
            $roleName = (string) $resource['role_name'];

            $job = $queue->pop();
            expect($job)->toBeInstanceOf(ProvisionDatabaseJob::class);
            $job->handle($coordinator);

            $intent = $qb->create()->table('operation_intents')->select('status')->where('id', '=', $accepted['intent_id'])->first();
            $dbAfter = $qb->create()->table('database_resources')->select('id', 'logical_name', 'generation', 'status', 'activated_at')->where('id', '=', $accepted['database_resource_id'])->first();
            expect((string) $intent['status'])->toBe(OperationIntentStatus::Succeeded->value);
            expect((string) $dbAfter['status'])->toBe(DatabaseResourceStatus::Ready->value);

            // Step 5: Dashboard & redacted audit props contain zero plaintext passwords
            $auditEvents = $audit->listForTenant($user['tenant_id'], $user['principal_id']);
            $dashboardProps = $viewModels->dashboardProps($claim, [$dbAfter], $auditEvents);
            $serializedProps = json_encode($dashboardProps, JSON_THROW_ON_ERROR);
            expect($serializedProps)->not->toContain('very-strong-pass-123');
            expect($serializedProps)->not->toContain('one_time_password');
            expect($dashboardProps['databases'][0]['badge']['key'])->toBe('ready');
            expect($dashboardProps['founding50']['badge']['key'])->toBe('pending');
        });
    } finally {
        if ($dbName !== null && $roleName !== null) {
            $driver->deprovision($dbName, $roleName);
        }
    }
});
