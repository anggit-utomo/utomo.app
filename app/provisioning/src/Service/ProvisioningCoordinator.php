<?php

declare(strict_types=1);

namespace App\Provisioning\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Contract\MembershipCheckerInterface;
use App\Capacity\Contract\AdmissionGateInterface;
use App\Provisioning\Contract\ProvisioningCoordinatorInterface;
use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Contract\StudioAgentAccessInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\EvidenceType;
use App\Provisioning\Enum\OperationIntentStatus;
use App\Provisioning\Exception\ProvisioningException;
use App\Provisioning\Job\ProvisionDatabaseJob;
use Marko\Core\Support\JsonEncoder;
use Marko\Cache\Contracts\CacheInterface;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;
use Marko\Encryption\Contracts\EncryptorInterface;
use Marko\Queue\QueueInterface;
use Throwable;

class ProvisioningCoordinator implements ProvisioningCoordinatorInterface
{
    private const string ACTION_PROVISION = 'database.provision';

    private const string LOGICAL_NAME_PATTERN = '/^[a-z][a-z0-9-]{2,47}$/';

    private const int MAX_IDEMPOTENCY_KEY_LENGTH = 128;

    // Advisory lock key namespace: 51000 (provisioning idempotency).
    private const int IDEMPOTENCY_LOCK_NAMESPACE = 51000;

    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly ProvisioningDriverInterface $driver,
        private readonly ?QueueInterface $queue = null,
        private readonly ?StudioAgentAccessInterface $studioAgentAccess = null,
        private readonly string $studioAgentRole = 'utomo_studio_agent',
        private readonly ?AdmissionGateInterface $admissionGate = null,
        private readonly ?CacheInterface $cache = null,
        private readonly ?EncryptorInterface $encryptor = null,
    ) {}

    /**
     * @return array{
     *     http_status: int,
     *     replayed: bool,
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     status: string,
     *     safe_to_redispatch: bool
     * }
     */
    public function acceptProvisionRequest(
        string $tenantId,
        string $projectId,
        string $principalId,
        string $logicalName,
        string $idempotencyKey,
    ): array {
        $trimmedKey = trim($idempotencyKey);
        if ($trimmedKey === '' || mb_strlen($trimmedKey) > self::MAX_IDEMPOTENCY_KEY_LENGTH) {
            throw ProvisioningException::invalidIdempotencyKey();
        }

        if (preg_match(self::LOGICAL_NAME_PATTERN, $logicalName) !== 1) {
            throw ProvisioningException::invalidLogicalName($logicalName);
        }

        $keyDigest = hash('sha256', $trimmedKey);
        $payloadFingerprint = hash('sha256', JsonEncoder::encode([
            'action' => self::ACTION_PROVISION,
            'tenant_id' => $tenantId,
            'project_id' => $projectId,
            'logical_name' => $logicalName,
        ]));

        /** @var array{http_status: int, replayed: bool, intent_id: string, database_resource_id: string, generation: int, status: string, safe_to_redispatch: bool} $result */
        $result = $this->transactions->transaction(function () use (
            $tenantId,
            $projectId,
            $principalId,
            $logicalName,
            $keyDigest,
            $payloadFingerprint,
        ): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);
            $this->admissionGate?->assertAdmissible();

            // Serialize first-time idempotency inserts for the same scope+key (PostgreSQL advisory lock).
            $lockKey = self::IDEMPOTENCY_LOCK_NAMESPACE + (abs(crc32($tenantId . ':' . $principalId . ':' . $keyDigest)) % 100000);
            $this->queryBuilder->create()->raw('SELECT pg_advisory_xact_lock(?)', [$lockKey]);

            $project = $this->queryBuilder->create()
                ->table('projects')
                ->select('id')
                ->where('id', '=', $projectId)
                ->where('tenant_id', '=', $tenantId)
                ->first();

            if ($project === null) {
                throw ProvisioningException::projectNotFound($tenantId, $projectId);
            }

            $existingRecord = $this->queryBuilder->create()
                ->table('idempotency_records')
                ->select('payload_fingerprint', 'operation_intent_id')
                ->where('tenant_id', '=', $tenantId)
                ->where('principal_id', '=', $principalId)
                ->where('action', '=', self::ACTION_PROVISION)
                ->where('key_digest', '=', $keyDigest)
                ->lockForUpdate()
                ->first();

            if ($existingRecord !== null) {
                if ((string) $existingRecord['payload_fingerprint'] !== $payloadFingerprint) {
                    throw ProvisioningException::idempotencyConflict(self::ACTION_PROVISION);
                }

                $intent = $this->queryBuilder->create()
                    ->table('operation_intents')
                    ->select('id', 'target_resource_id', 'target_generation', 'status', 'safe_to_redispatch')
                    ->where('id', '=', (string) $existingRecord['operation_intent_id'])
                    ->first();

                if ($intent === null) {
                    throw ProvisioningException::intentNotFound((string) $existingRecord['operation_intent_id']);
                }

                return $this->acceptedResponse(
                    replayed: true,
                    intentId: (string) $intent['id'],
                    resourceId: (string) $intent['target_resource_id'],
                    generation: (int) $intent['target_generation'],
                    status: (string) $intent['status'],
                    safeToRedispatch: (bool) $intent['safe_to_redispatch'],
                );
            }

            $resourceId = self::uuidV4();
            $intentId = self::uuidV4();
            $suffix = substr(str_replace('-', '', $resourceId), 0, 12);
            $dbName = 'utomo_db_' . $suffix;
            $roleName = 'utomo_role_' . $suffix;
            $generation = 1;

            $this->queryBuilder->create()
                ->table('database_resources')
                ->insert([
                    'id' => $resourceId,
                    'tenant_id' => $tenantId,
                    'project_id' => $projectId,
                    'logical_name' => $logicalName,
                    'db_name' => $dbName,
                    'role_name' => $roleName,
                    'generation' => $generation,
                    'status' => DatabaseResourceStatus::Provisioning,
                ]);

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->insert([
                    'id' => $intentId,
                    'tenant_id' => $tenantId,
                    'principal_id' => $principalId,
                    'action' => self::ACTION_PROVISION,
                    'target_resource_id' => $resourceId,
                    'target_generation' => $generation,
                    'status' => OperationIntentStatus::Accepted,
                    'safe_to_redispatch' => false,
                ]);

            $this->queryBuilder->create()
                ->table('idempotency_records')
                ->insert(
                    [
                        'tenant_id' => $tenantId,
                        'principal_id' => $principalId,
                        'action' => self::ACTION_PROVISION,
                        'key_digest' => $keyDigest,
                        'payload_fingerprint' => $payloadFingerprint,
                        'operation_intent_id' => $intentId,
                    ],
                    primaryKey: 'key_digest',
                );

            $this->recordAudit(
                tenantId: $tenantId,
                principalId: $principalId,
                action: 'database.provision_accepted',
                resourceId: $resourceId,
                generation: $generation,
                outcome: 'accepted',
                status: OperationIntentStatus::Accepted->value,
            );

            return $this->acceptedResponse(
                replayed: false,
                intentId: $intentId,
                resourceId: $resourceId,
                generation: $generation,
                status: OperationIntentStatus::Accepted->value,
                safeToRedispatch: false,
            );
        });

        // Dispatch only for fresh (non-replayed) intents after transaction commits.
        if (!$result['replayed'] && $this->queue !== null) {
            $this->queue->push(new ProvisionDatabaseJob($result['intent_id']));
        }

        return $result;
    }

    /**
     * @return array{
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     intent_status: string,
     *     resource_status: string,
     *     safe_to_redispatch: bool,
     *     one_time_password?: string
     * }
     */
    public function executeProvisionIntent(string $intentId): array
    {
        /** @var array{intent_id: string, tenant_id: string, principal_id: string, resource_id: string, generation: int, db_name: string, role_name: string} $context */
        $context = $this->transactions->transaction(function () use ($intentId): array {
            $intent = $this->queryBuilder->create()
                ->table('operation_intents')
                ->select('id', 'tenant_id', 'principal_id', 'target_resource_id', 'target_generation', 'status', 'safe_to_redispatch')
                ->where('id', '=', $intentId)
                ->lockForUpdate()
                ->first();

            if ($intent === null) {
                throw ProvisioningException::intentNotFound($intentId);
            }

            if ((string) $intent['status'] !== OperationIntentStatus::Accepted->value) {
                throw ProvisioningException::notSafeToRedispatch(
                    $intentId,
                    (string) $intent['status'],
                    (bool) $intent['safe_to_redispatch'],
                );
            }

            $resourceId = (string) $intent['target_resource_id'];
            $generation = (int) $intent['target_generation'];

            $resource = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'db_name', 'role_name')
                ->where('id', '=', $resourceId)
                ->where('tenant_id', '=', (string) $intent['tenant_id'])
                ->where('generation', '=', $generation)
                ->first();

            if ($resource === null) {
                throw ProvisioningException::intentNotFound($intentId);
            }

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->where('id', '=', $intentId)
                ->where('status', '=', OperationIntentStatus::Accepted)
                ->update([
                    'status' => OperationIntentStatus::InProgress,
                    'updated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            return [
                'intent_id' => $intentId,
                'tenant_id' => (string) $intent['tenant_id'],
                'principal_id' => (string) $intent['principal_id'],
                'resource_id' => $resourceId,
                'generation' => $generation,
                'db_name' => (string) $resource['db_name'],
                'role_name' => (string) $resource['role_name'],
            ];
        });

        $initialPassword = bin2hex(random_bytes(24));

        try {
            $this->driver->provision($context['db_name'], $context['role_name'], $initialPassword);
            $connected = $this->driver->verifyConnectivity($context['db_name'], $context['role_name'], $initialPassword);

            if (!$connected) {
                throw ProvisioningException::ambiguousOutcome($intentId, 'Connectivity check failed after provision call.');
            }

            if ($this->studioAgentAccess !== null && $this->studioAgentRole !== '') {
                $this->studioAgentAccess->grantStudioAgent($context['db_name'], $context['role_name'], $this->studioAgentRole);
            }
        } catch (Throwable $exception) {
            return $this->markOutcomeUnknown($context, $exception->getMessage());
        }

        /** @var array{intent_id: string, database_resource_id: string, generation: int, intent_status: string, resource_status: string, safe_to_redispatch: bool, one_time_password: string} $completed */
        $completed = $this->transactions->transaction(function () use ($context, $initialPassword): array {
            $this->queryBuilder->create()
                ->table('database_resources')
                ->where('id', '=', $context['resource_id'])
                ->where('generation', '=', $context['generation'])
                ->where('status', '=', DatabaseResourceStatus::Provisioning)
                ->update(['status' => DatabaseResourceStatus::Ready]);

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->where('id', '=', $context['intent_id'])
                ->where('status', '=', OperationIntentStatus::InProgress)
                ->update([
                    'status' => OperationIntentStatus::Succeeded,
                    'safe_to_redispatch' => false,
                    'updated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            $this->queryBuilder->create()
                ->table('credential_refs')
                ->insert([
                    'id' => self::uuidV4(),
                    'database_resource_id' => $context['resource_id'],
                    'generation' => $context['generation'],
                    'version' => 1,
                    'revoked_at' => null,
                    'revocation_verified_at' => null,
                ]);

            $this->queryBuilder->create()
                ->table('outcome_evidences')
                ->insert([
                    'id' => self::uuidV4(),
                    'operation_intent_id' => $context['intent_id'],
                    'database_resource_id' => $context['resource_id'],
                    'generation' => $context['generation'],
                    'evidence_type' => EvidenceType::ProvisionVerified,
                    'summary_json' => JsonEncoder::encode([
                        'verified' => true,
                        'connectivity_verified' => true,
                    ]),
                ]);

            $this->recordAudit(
                tenantId: $context['tenant_id'],
                principalId: $context['principal_id'],
                action: 'database.provision_succeeded',
                resourceId: $context['resource_id'],
                generation: $context['generation'],
                outcome: 'succeeded',
                status: DatabaseResourceStatus::Ready->value,
            );

            return [
                ...$this->executionResponse(
                    intentId: $context['intent_id'],
                    resourceId: $context['resource_id'],
                    generation: $context['generation'],
                    intentStatus: OperationIntentStatus::Succeeded->value,
                    resourceStatus: DatabaseResourceStatus::Ready->value,
                ),
                'one_time_password' => $initialPassword,
            ];
        });

        // Cache initial v1 password encrypted with short TTL for single-use UI retrieval.
        // Never persisted in PostgreSQL; consumed and deleted on first read.
        if ($this->cache !== null && $this->encryptor !== null) {
            $cacheKey = sprintf('initial_cred:%s:%s', $context['tenant_id'], $context['resource_id']);
            $aad = sprintf('initial_cred:%s:%s:%d', $context['tenant_id'], $context['resource_id'], $context['generation']);
            $this->cache->set($cacheKey, $this->encryptor->encrypt($initialPassword, $aad), 300);
        }

        return $completed;
    }

    /**
     * @param array{intent_id: string, tenant_id: string, principal_id: string, resource_id: string, generation: int, db_name: string, role_name: string} $context
     * @return array{
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     intent_status: string,
     *     resource_status: string,
     *     safe_to_redispatch: bool
     * }
     */
    private function markOutcomeUnknown(array $context, string $reason): array
    {
        $reasonCode = $reason !== '' ? 'driver_ambiguous_failure' : 'unknown';

        /** @var array{intent_id: string, database_resource_id: string, generation: int, intent_status: string, resource_status: string, safe_to_redispatch: bool} $unknown */
        $unknown = $this->transactions->transaction(function () use ($context, $reasonCode): array {
            $this->queryBuilder->create()
                ->table('database_resources')
                ->where('id', '=', $context['resource_id'])
                ->where('generation', '=', $context['generation'])
                ->where('status', '=', DatabaseResourceStatus::Provisioning)
                ->update(['status' => DatabaseResourceStatus::Unknown]);

            $this->queryBuilder->create()
                ->table('operation_intents')
                ->where('id', '=', $context['intent_id'])
                ->where('status', '=', OperationIntentStatus::InProgress)
                ->update([
                    'status' => OperationIntentStatus::OutcomeUnknown,
                    'safe_to_redispatch' => false,
                    'updated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                ]);

            $this->recordAudit(
                tenantId: $context['tenant_id'],
                principalId: $context['principal_id'],
                action: 'database.provision_outcome_unknown',
                resourceId: $context['resource_id'],
                generation: $context['generation'],
                outcome: 'outcome_unknown',
                status: OperationIntentStatus::OutcomeUnknown->value,
                reasonCode: $reasonCode,
            );

            return $this->executionResponse(
                intentId: $context['intent_id'],
                resourceId: $context['resource_id'],
                generation: $context['generation'],
                intentStatus: OperationIntentStatus::OutcomeUnknown->value,
                resourceStatus: DatabaseResourceStatus::Unknown->value,
            );
        });

        return $unknown;
    }

    /**
     * @return array{
     *     http_status: int,
     *     replayed: bool,
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     status: string,
     *     safe_to_redispatch: bool
     * }
     */
    private function acceptedResponse(
        bool $replayed,
        string $intentId,
        string $resourceId,
        int $generation,
        string $status,
        bool $safeToRedispatch,
    ): array {
        return [
            'http_status' => 202,
            'replayed' => $replayed,
            'intent_id' => $intentId,
            'database_resource_id' => $resourceId,
            'generation' => $generation,
            'status' => $status,
            'safe_to_redispatch' => $safeToRedispatch,
        ];
    }

    /**
     * @return array{
     *     intent_id: string,
     *     database_resource_id: string,
     *     generation: int,
     *     intent_status: string,
     *     resource_status: string,
     *     safe_to_redispatch: bool
     * }
     */
    private function executionResponse(
        string $intentId,
        string $resourceId,
        int $generation,
        string $intentStatus,
        string $resourceStatus,
    ): array {
        return [
            'intent_id' => $intentId,
            'database_resource_id' => $resourceId,
            'generation' => $generation,
            'intent_status' => $intentStatus,
            'resource_status' => $resourceStatus,
            'safe_to_redispatch' => false,
        ];
    }

    private function recordAudit(
        string $tenantId,
        string $principalId,
        string $action,
        string $resourceId,
        int $generation,
        string $outcome,
        string $status,
        ?string $reasonCode = null,
    ): void {
        $metadata = [
            'resource_id' => $resourceId,
            'generation' => $generation,
            'status' => $status,
        ];
        if ($reasonCode !== null) {
            $metadata['reason_code'] = $reasonCode;
        }

        $this->auditLogger->record(
            id: self::uuidV4(),
            tenantId: $tenantId,
            principalId: $principalId,
            action: $action,
            targetType: 'database_resource',
            targetId: $resourceId,
            targetGeneration: $generation,
            outcome: $outcome,
            metadata: $metadata,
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
