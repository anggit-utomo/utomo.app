<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Provisioning\Service\HybridActivationObserver;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\QueryBuilderInterface;

function unusedQueryBuilderFactory(): QueryBuilderFactoryInterface
{
    return new class implements QueryBuilderFactoryInterface {
        public function create(): QueryBuilderInterface
        {
            throw UnsupportedFeatureException::forDriver(
                feature: 'query_builder',
                driver: 'unused-unit-stub',
                suggestion: 'Use a real PgSqlQueryBuilder in feature tests.',
            );
        }
    };
}

function unusedTransactionManager(): TransactionInterface
{
    return new class implements TransactionInterface {
        public function beginTransaction(): void {}

        public function commit(): void {}

        public function rollback(): void {}

        public function inTransaction(): bool
        {
            return false;
        }

        public function transactionLevel(): int
        {
            return 0;
        }

        public function transaction(callable $callback, int $attempts = 1, int|Closure|null $backoff = null): mixed
        {
            return $callback();
        }

        public function afterCommit(callable $callback): void {}

        public function afterRollback(callable $callback): void {}
    };
}

function unusedAuditLogger(): AuditLoggerInterface
{
    return new class implements AuditLoggerInterface {
        public function record(
            string $id,
            string $tenantId,
            ?string $principalId,
            string $action,
            string $targetType,
            ?string $targetId,
            ?int $targetGeneration,
            string $outcome,
            array $metadata = [],
        ): void {}

        public function listForTenant(string $tenantId, string $actorPrincipalId, int $limit = 50): array
        {
            return [];
        }

        public function assertAllowlistedMetadata(array $metadata): array
        {
            return $metadata;
        }
    };
}

it('ignores excluded internal roles, Studio application names, and non-authorization log lines', function (string $line): void {
    $observer = new HybridActivationObserver(
        unusedQueryBuilderFactory(),
        unusedTransactionManager(),
        unusedAuditLogger(),
    );

    expect($observer->parseAndObserveLogLine($line))->toBeFalse();
})->with([
    '2026-12-25 00:00:00 UTC [10] LOG:  statement: SELECT password FROM secret;',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection received: host=10.0.0.5 port=54321',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_tenant_admin database=utomo_db_1 application_name=psql',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_control_probe database=utomo_db_1 application_name=health',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_studio_agent database=utomo_db_1 application_name=studio',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_role_1 database=utomo_db_1 application_name=utomo-studio',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_role_1 database=utomo_db_1 application_name=utomo-health-probe',
    '2026-12-25 00:00:00 UTC [10] LOG:  connection authorized: user=utomo_role_1 database=utomo_db_1 application_name=utomo-control-plane',
]);
