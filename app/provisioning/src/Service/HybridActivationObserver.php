<?php

declare(strict_types=1);

namespace App\Provisioning\Service;

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Contract\ActivationObserverInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Enum\EvidenceType;
use Marko\Core\Support\JsonEncoder;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\Sql;
use Throwable;

class HybridActivationObserver implements ActivationObserverInterface
{
    /** @var list<string> */
    public const array DEFAULT_EXCLUDED_ROLES = [
        'utomo_tenant_admin',
        'utomo_control_probe',
        'utomo_studio_agent',
    ];

    /** @var list<string> */
    public const array DEFAULT_EXCLUDED_APPS = [
        'utomo-control-plane',
        'utomo-health-probe',
        'utomo-studio',
    ];

    /**
     * @param list<string> $excludedRoles
     * @param list<string> $excludedApps
     */
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly AuditLoggerInterface $auditLogger,
        private readonly array $excludedRoles = self::DEFAULT_EXCLUDED_ROLES,
        private readonly array $excludedApps = self::DEFAULT_EXCLUDED_APPS,
    ) {}

    public function observeConnectionEvent(
        string $dbName,
        string $roleName,
        string $applicationName,
        string $source,
    ): bool {
        $normalizedRole = strtolower(trim($roleName));
        $normalizedApp = strtolower(trim($applicationName));

        if ($dbName === '' || $normalizedRole === '') {
            return false;
        }

        if ($this->isExcluded($normalizedRole, $normalizedApp)) {
            return false;
        }

        $safeSource = $source === 'log_connections' ? 'log_connections' : 'pg_stat_activity';
        $safeAppName = mb_substr(trim($applicationName), 0, 64);

        try {
            /** @var bool $activated */
            $activated = $this->transactions->transaction(function () use ($dbName, $roleName, $safeSource, $safeAppName): bool {
                $resource = $this->queryBuilder->create()
                    ->table('database_resources')
                    ->select('id', 'tenant_id', 'generation', 'activated_at')
                    ->where('db_name', '=', $dbName)
                    ->where('role_name', '=', $roleName)
                    ->where('status', '=', DatabaseResourceStatus::Ready)
                    ->lockForUpdate()
                    ->first();

                if ($resource === null || $resource['activated_at'] !== null) {
                    return false;
                }

                $resourceId = (string) $resource['id'];
                $tenantId = (string) $resource['tenant_id'];
                $generation = (int) $resource['generation'];

                $existingEvidence = $this->queryBuilder->create()
                    ->table('outcome_evidences')
                    ->select('id')
                    ->where('database_resource_id', '=', $resourceId)
                    ->where('generation', '=', $generation)
                    ->where('evidence_type', '=', EvidenceType::ExternalActivation)
                    ->first();

                if ($existingEvidence !== null) {
                    return false;
                }

                $this->queryBuilder->create()
                    ->table('outcome_evidences')
                    ->insert([
                        'id' => self::uuidV4(),
                        'operation_intent_id' => null,
                        'database_resource_id' => $resourceId,
                        'generation' => $generation,
                        'evidence_type' => EvidenceType::ExternalActivation,
                        'summary_json' => JsonEncoder::encode([
                            'source' => $safeSource,
                            'application_name' => $safeAppName,
                        ]),
                    ]);

                $this->queryBuilder->create()
                    ->table('database_resources')
                    ->where('id', '=', $resourceId)
                    ->where('generation', '=', $generation)
                    ->whereNull('activated_at')
                    ->update([
                        'activated_at' => Sql::expr('CURRENT_TIMESTAMP'),
                    ]);

                $this->auditLogger->record(
                    id: self::uuidV4(),
                    tenantId: $tenantId,
                    principalId: null,
                    action: 'database.activated',
                    targetType: 'database_resource',
                    targetId: $resourceId,
                    targetGeneration: $generation,
                    outcome: 'succeeded',
                    metadata: [
                        'resource_id' => $resourceId,
                        'generation' => $generation,
                        'method' => $safeSource,
                    ],
                );

                return true;
            });

            return $activated;
        } catch (Throwable $exception) {
            if ($this->isUniqueActivationViolation($exception)) {
                return false;
            }

            throw $exception;
        }
    }

    public function parseAndObserveLogLine(string $logLine): bool
    {
        // Only inspect PostgreSQL log_connections=on authorization lines; never parse SQL/statement lines.
        if (!str_contains($logLine, 'connection authorized:')) {
            return false;
        }

        if (preg_match('/user=([^\s]+)\s+database=([^\s]+)/', $logLine, $matches) !== 1) {
            return false;
        }

        $roleName = $matches[1];
        $dbName = $matches[2];
        $applicationName = '';

        if (preg_match('/application_name=([^\s]+)/', $logLine, $appMatches) === 1) {
            $applicationName = $appMatches[1];
        }

        return $this->observeConnectionEvent($dbName, $roleName, $applicationName, 'log_connections');
    }

    /**
     * @param list<array{datname?: string|null, usename?: string|null, application_name?: string|null}> $sessions
     */
    public function pollActiveSessions(array $sessions): int
    {
        $activatedCount = 0;

        foreach ($sessions as $session) {
            $dbName = (string) ($session['datname'] ?? '');
            $roleName = (string) ($session['usename'] ?? '');
            $applicationName = (string) ($session['application_name'] ?? '');

            if ($this->observeConnectionEvent($dbName, $roleName, $applicationName, 'pg_stat_activity')) {
                $activatedCount++;
            }
        }

        return $activatedCount;
    }

    private function isExcluded(string $normalizedRole, string $normalizedApp): bool
    {
        foreach ($this->excludedRoles as $excludedRole) {
            if ($normalizedRole === strtolower($excludedRole)) {
                return true;
            }
        }

        if ($normalizedApp === '') {
            return false;
        }

        foreach ($this->excludedApps as $excludedApp) {
            if ($normalizedApp === strtolower($excludedApp)) {
                return true;
            }
        }

        return false;
    }

    private function isUniqueActivationViolation(Throwable $exception): bool
    {
        $current = $exception;
        while ($current !== null) {
            $isUnique = (string) $current->getCode() === '23505' || str_contains($current->getMessage(), '23505');
            if ($isUnique && str_contains($current->getMessage(), 'outcome_evidences_unique_external_activation')) {
                return true;
            }
            $current = $current->getPrevious();
        }

        return false;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
