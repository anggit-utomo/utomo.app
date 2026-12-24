<?php

declare(strict_types=1);

use App\Audit\Service\AuditLogger;
use App\Identity\Service\AuthService;
use App\Identity\Service\SignupService;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\OperationIntentStatus;
use App\Provisioning\Job\ProvisionDatabaseJob;
use App\Provisioning\Service\ProvisioningCoordinator;
use App\Tenancy\Service\TenantService;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Queue\JobInterface;
use Marko\Queue\PushResult;
use Marko\Queue\QueueInterface;
use Time\Duration;

function recordingQueue(array &$pushed): QueueInterface
{
    return new class($pushed) implements QueueInterface {
        /** @param list<JobInterface> $pushed */
        public function __construct(private array &$pushed) {}

        public function push(JobInterface $job, ?string $queue = null): PushResult
        {
            $id = 'job-' . (count($this->pushed) + 1);
            $job->setId($id);
            $this->pushed[] = $job;

            return PushResult::pushed($id);
        }

        public function later(Duration $delay, JobInterface $job, ?string $queue = null): PushResult
        {
            throw UnsupportedFeatureException::forDriver('later', 'recording-queue-stub', 'Use push() in this test.');
        }

        public function pop(?string $queue = null, bool $block = false): ?JobInterface
        {
            return array_shift($this->pushed);
        }

        public function size(?string $queue = null): int
        {
            return count($this->pushed);
        }

        public function clear(?string $queue = null): int
        {
            $count = count($this->pushed);
            $this->pushed = [];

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
}

function queueNoopDriver(): ProvisioningDriverInterface
{
    return new class implements ProvisioningDriverInterface {
        public function provision(string $dbName, string $roleName, string $password): void {}

        public function verifyConnectivity(string $dbName, string $roleName, string $password): bool
        {
            return true;
        }

        public function rotatePassword(string $roleName, string $newPassword): void {}

        public function terminateActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function countActiveSessions(string $dbName, string $roleName): int
        {
            return 0;
        }

        public function setLoginEnabled(string $roleName, bool $enabled): void
        {
            throw UnsupportedFeatureException::forDriver('set_login_enabled', 'queue-noop-stub', 'Not used in queue dispatch test.');
        }

        public function resourceExistsInCatalog(string $dbName, string $roleName): array
        {
            throw UnsupportedFeatureException::forDriver('resource_exists_in_catalog', 'queue-noop-stub', 'Not used in queue dispatch test.');
        }

        public function deprovision(string $dbName, string $roleName): void
        {
            throw UnsupportedFeatureException::forDriver('deprovision', 'queue-noop-stub', 'Not used in queue dispatch test.');
        }
    };
}

it('pushes ProvisionDatabaseJob once for fresh requests, skips duplicate push on replay, and executes via handle()', function (): void {
    runInRollback(function (PDO $pdo): void {
        $conn = pdoConnectionAdapter($pdo);
        $qb = pdoQueryBuilderFactory($conn);
        $auth = new AuthService($conn, $conn);
        $tenancy = new TenantService($conn, $conn);
        $audit = new AuditLogger($conn, $tenancy);
        $signup = new SignupService($auth, $tenancy, $audit, $conn);

        /** @var list<JobInterface> $pushed */
        $pushed = [];
        $queue = recordingQueue($pushed);
        $coordinator = new ProvisioningCoordinator($qb, $conn, $tenancy, $audit, queueNoopDriver(), $queue);

        $user = $signup->signup('job@utomo.test', 'very-strong-pass-123', 'Job Tenant');

        $first = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'async-db',
            'idem-key-job',
        );
        expect($pushed)->toHaveCount(1);
        expect($pushed[0])->toBeInstanceOf(ProvisionDatabaseJob::class);
        expect($pushed[0]->maxAttempts)->toBe(1);

        // Replay must NOT enqueue a duplicate job
        $replay = $coordinator->acceptProvisionRequest(
            $user['tenant_id'],
            $user['project_id'],
            $user['principal_id'],
            'async-db',
            'idem-key-job',
        );
        expect($replay['replayed'])->toBeTrue();
        expect($pushed)->toHaveCount(1);

        // Round-trip serialization check + worker handle() execution
        $job = $queue->pop();
        expect($job)->toBeInstanceOf(ProvisionDatabaseJob::class);
        $restored = ProvisionDatabaseJob::unserialize($job->serialize());
        expect($restored->intentId)->toBe($first['intent_id']);

        $restored->handle($coordinator);

        $intent = $qb->create()->table('operation_intents')->select('status')->where('id', '=', $first['intent_id'])->first();
        $resource = $qb->create()->table('database_resources')->select('status')->where('id', '=', $first['database_resource_id'])->first();
        expect((string) $intent['status'])->toBe(OperationIntentStatus::Succeeded->value);
        expect((string) $resource['status'])->toBe(DatabaseResourceStatus::Ready->value);
    });
});
