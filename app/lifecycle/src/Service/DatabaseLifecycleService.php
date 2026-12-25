<?php

declare(strict_types=1);

namespace App\Lifecycle\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Lifecycle\Contract\DatabaseLifecycleServiceInterface;
use App\Lifecycle\Exception\LifecycleException;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Contract\StudioAgentAccessInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Enum\OperationIntentStatus;
use Marko\Core\Support\JsonEncoder;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;
use Throwable;

class DatabaseLifecycleService implements DatabaseLifecycleServiceInterface
{
    private const int MAX_POLL_ATTEMPTS = 5;

    private const int POLL_SLEEP_US = 20000;

    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly ProvisioningDriverInterface $driver,
        private readonly ?StudioAgentAccessInterface $studioAgentAccess = null,
        private readonly string $studioAgentRole = 'utomo_studio_agent',
    ) {}

    /**
     * @return array{status: string, terminated_sessions: int, active_sessions_after: int}
     */
    public function suspend(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array
    {
        $resource = $this->lockResource($tenantId, $principalId, $databaseResourceId, $generation);
        if ($resource['status'] !== DatabaseResourceStatus::Ready->value) {
            throw LifecycleException::invalidTransition($databaseResourceId, $resource['status'], DatabaseResourceStatus::Suspended->value);
        }

        $this->driver->setLoginEnabled($resource['role_name'], false);
        if ($this->studioAgentAccess !== null && $this->studioAgentRole !== '') {
            $this->studioAgentAccess->revokeStudioAgent($resource['db_name'], $resource['role_name'], $this->studioAgentRole);
        }
        $terminated = $this->driver->terminateActiveSessions($resource['db_name'], $resource['role_name']);
        $activeAfter = $this->pollUntilZero($resource['db_name'], $resource['role_name']);

        $this->transactions->transaction(function () use ($tenantId, $principalId, $databaseResourceId, $generation): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $affected = $this->queryBuilder->create()
                ->table('database_resources')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->where('status', '=', DatabaseResourceStatus::Ready)
                ->update(['status' => DatabaseResourceStatus::Suspended]);

            if ($affected === 0) {
                throw LifecycleException::invalidTransition($databaseResourceId, 'unknown', DatabaseResourceStatus::Suspended->value);
            }

            $this->recordAudit($tenantId, $principalId, 'database.suspended', $databaseResourceId, $generation, DatabaseResourceStatus::Suspended->value);
        });

        return [
            'status' => DatabaseResourceStatus::Suspended->value,
            'terminated_sessions' => $terminated,
            'active_sessions_after' => $activeAfter,
        ];
    }

    /**
     * @return array{status: string}
     */
    public function resume(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array
    {
        $resource = $this->lockResource($tenantId, $principalId, $databaseResourceId, $generation);
        if ($resource['status'] !== DatabaseResourceStatus::Suspended->value) {
            throw LifecycleException::invalidTransition($databaseResourceId, $resource['status'], DatabaseResourceStatus::Ready->value);
        }

        $this->driver->setLoginEnabled($resource['role_name'], true);
        if ($this->studioAgentAccess !== null && $this->studioAgentRole !== '') {
            $this->studioAgentAccess->grantStudioAgent($resource['db_name'], $resource['role_name'], $this->studioAgentRole);
        }

        $this->transactions->transaction(function () use ($tenantId, $principalId, $databaseResourceId, $generation): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $affected = $this->queryBuilder->create()
                ->table('database_resources')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->where('status', '=', DatabaseResourceStatus::Suspended)
                ->update(['status' => DatabaseResourceStatus::Ready]);

            if ($affected === 0) {
                throw LifecycleException::invalidTransition($databaseResourceId, 'unknown', DatabaseResourceStatus::Ready->value);
            }

            $this->recordAudit($tenantId, $principalId, 'database.resumed', $databaseResourceId, $generation, DatabaseResourceStatus::Ready->value);
        });

        return [
            'status' => DatabaseResourceStatus::Ready->value,
        ];
    }

    /**
     * @return array{intent_id: string, status: string, reclamation_verified: bool, terminated_sessions: int}
     */
    public function delete(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array
    {
        $resource = $this->lockResource($tenantId, $principalId, $databaseResourceId, $generation);
        if ($resource['status'] === DatabaseResourceStatus::Deleted->value) {
            throw LifecycleException::invalidTransition($databaseResourceId, $resource['status'], DatabaseResourceStatus::Deleted->value);
        }

        $intentId = self::uuidV4();
        $this->transactions->transaction(function () use ($intentId, $tenantId, $principalId, $databaseResourceId, $generation): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->insert([
                    'id' => $intentId,
                    'tenant_id' => $tenantId,
                    'principal_id' => $principalId,
                    'action' => 'database.delete',
                    'target_resource_id' => $databaseResourceId,
                    'target_generation' => $generation,
                    'status' => OperationIntentStatus::InProgress,
                    'safe_to_redispatch' => false,
                ]);
        });

        $deprovisionStarted = false;
        try {
            $this->driver->setLoginEnabled($resource['role_name'], false);
            if ($this->studioAgentAccess !== null && $this->studioAgentRole !== '') {
                $this->studioAgentAccess->revokeStudioAgent($resource['db_name'], $resource['role_name'], $this->studioAgentRole);
            }
            $terminated = $this->driver->terminateActiveSessions($resource['db_name'], $resource['role_name']);
            $activeAfter = $this->pollUntilZero($resource['db_name'], $resource['role_name']);
            if ($activeAfter > 0) {
                throw LifecycleException::reclamationFailed($databaseResourceId, sprintf('%d active sessions remain.', $activeAfter));
            }

            $deprovisionStarted = true;
            $this->driver->deprovision($resource['db_name'], $resource['role_name']);
            $catalog = $this->driver->resourceExistsInCatalog($resource['db_name'], $resource['role_name']);
            if ($catalog['database_exists'] || $catalog['role_exists']) {
                throw LifecycleException::reclamationFailed($databaseResourceId, 'Database or role still present in PostgreSQL catalogs.');
            }
        } catch (Throwable $exception) {
            $this->markIntentStatus(
                $intentId,
                $deprovisionStarted ? OperationIntentStatus::OutcomeUnknown : OperationIntentStatus::Failed,
            );

            throw $exception;
        }

        $this->transactions->transaction(function () use ($intentId, $tenantId, $principalId, $databaseResourceId, $generation, $terminated): void {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $affected = $this->queryBuilder->create()
                ->table('database_resources')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->where('status', '!=', DatabaseResourceStatus::Deleted)
                ->update(['status' => DatabaseResourceStatus::Deleted]);

            if ($affected === 0) {
                throw LifecycleException::invalidTransition($databaseResourceId, DatabaseResourceStatus::Deleted->value, DatabaseResourceStatus::Deleted->value);
            }

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->where('id', '=', $intentId)
                ->where('status', '=', OperationIntentStatus::InProgress)
                ->update([
                    'status' => OperationIntentStatus::Succeeded,
                    'safe_to_redispatch' => false,
                    'updated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            $this->queryBuilder->create()
                ->table('outcome_evidences')
                ->insert([
                    'id' => self::uuidV4(),
                    'operation_intent_id' => $intentId,
                    'database_resource_id' => $databaseResourceId,
                    'generation' => $generation,
                    // Schema CHECK constraint on outcome_evidences.evidence_type currently allows
                    // provision_verified, external_activation, and revocation_verified.
                    'evidence_type' => EvidenceType::RevocationVerified,
                    'summary_json' => JsonEncoder::encode([
                        'reclamation_verified' => true,
                        'database_exists' => false,
                        'role_exists' => false,
                        'terminated_sessions' => $terminated,
                    ]),
                ]);

            $this->recordAudit($tenantId, $principalId, 'database.deleted', $databaseResourceId, $generation, DatabaseResourceStatus::Deleted->value);
        });

        return [
            'intent_id' => $intentId,
            'status' => DatabaseResourceStatus::Deleted->value,
            'reclamation_verified' => true,
            'terminated_sessions' => $terminated,
        ];
    }

    private function markIntentStatus(string $intentId, OperationIntentStatus $status): void
    {
        $this->transactions->transaction(function () use ($intentId, $status): void {
            $this->queryBuilder->create()
                ->table('operation_intents')
                ->where('id', '=', $intentId)
                ->where('status', '=', OperationIntentStatus::InProgress)
                ->update([
                    'status' => $status,
                    'safe_to_redispatch' => false,
                    'updated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);
        });
    }

    /**
     * @return array{db_name: string, role_name: string, status: string}
     */
    private function lockResource(string $tenantId, string $principalId, string $databaseResourceId, int $generation): array
    {
        /** @var array{db_name: string, role_name: string, status: string} $resource */
        $resource = $this->transactions->transaction(function () use ($tenantId, $principalId, $databaseResourceId, $generation): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $row = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('db_name', 'role_name', 'status')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw LifecycleException::resourceNotFound($tenantId, $databaseResourceId, $generation);
            }

            return [
                'db_name' => (string) $row['db_name'],
                'role_name' => (string) $row['role_name'],
                'status' => (string) $row['status'],
            ];
        });

        return $resource;
    }

    private function pollUntilZero(string $dbName, string $roleName): int
    {
        $active = $this->driver->countActiveSessions($dbName, $roleName);
        for ($attempt = 1; $active > 0 && $attempt < self::MAX_POLL_ATTEMPTS; $attempt++) {
            usleep(self::POLL_SLEEP_US);
            $active = $this->driver->countActiveSessions($dbName, $roleName);
        }

        return $active;
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $action,
        string $resourceId,
        int $generation,
        string $status,
    ): void {
        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'database_resource',
            targetId: $resourceId,
            targetGeneration: $generation,
            outcome: 'succeeded',
            metadata: [
                'resource_id' => $resourceId,
                'generation' => $generation,
                'status' => $status,
            ],
        );
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
