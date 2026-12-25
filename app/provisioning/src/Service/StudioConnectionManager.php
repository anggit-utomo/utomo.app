<?php

declare(strict_types=1);

namespace App\Provisioning\Service;

use App\Audit\Contract\MembershipCheckerInterface;
use App\Provisioning\Contract\StudioConnectionManagerInterface;
use App\Provisioning\Enum\DatabaseResourceStatus;
use App\Provisioning\Exception\StudioConnectionException;
use App\Provisioning\Support\PgsqlIdentifierGuard;
use Closure;
use InvalidArgumentException;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use PDO;
use Throwable;

class StudioConnectionManager implements StudioConnectionManagerInterface
{
    /**
     * @param Closure(string $database, string $username, string $password, string $applicationName): PDO $connectionFactory
     */
    public function __construct(
        private readonly QueryBuilderFactoryInterface $queryBuilder,
        private readonly TransactionInterface $transactions,
        private readonly MembershipCheckerInterface $membershipChecker,
        private readonly string $agentUsername,
        private readonly string $agentPassword,
        private readonly string $applicationName,
        private readonly Closure $connectionFactory,
    ) {}

    public function withTenantConnection(
        string $tenantId,
        string $principalId,
        string $databaseResourceId,
        int $generation,
        callable $callback,
    ): mixed {
        if ($this->agentPassword === '') {
            throw StudioConnectionException::agentPasswordMissing();
        }

        /** @var array{id: string, tenant_id: string, logical_name: string, db_name: string, role_name: string, generation: int} $resource */
        $resource = $this->transactions->transaction(function () use (
            $tenantId,
            $principalId,
            $databaseResourceId,
            $generation,
        ): array {
            $this->membershipChecker->assertMembership($principalId, $tenantId);

            $row = $this->queryBuilder->create()
                ->table('database_resources')
                ->select('id', 'tenant_id', 'logical_name', 'db_name', 'role_name', 'generation', 'status')
                ->where('id', '=', $databaseResourceId)
                ->where('tenant_id', '=', $tenantId)
                ->where('generation', '=', $generation)
                ->first();

            if ($row === null) {
                throw StudioConnectionException::resourceUnavailable($databaseResourceId, $generation, 'resource not found for tenant and generation');
            }

            if ((string) $row['status'] !== DatabaseResourceStatus::Ready->value) {
                throw StudioConnectionException::resourceUnavailable(
                    $databaseResourceId,
                    $generation,
                    sprintf('resource status is "%s"', (string) $row['status']),
                );
            }

            $dbName = (string) $row['db_name'];
            $roleName = (string) $row['role_name'];
            $this->assertValidIdentifier($dbName);
            $this->assertValidIdentifier($roleName);

            return [
                'id' => (string) $row['id'],
                'tenant_id' => (string) $row['tenant_id'],
                'logical_name' => (string) $row['logical_name'],
                'db_name' => $dbName,
                'role_name' => $roleName,
                'generation' => (int) $row['generation'],
            ];
        });

        $pdo = ($this->connectionFactory)(
            $resource['db_name'],
            $this->agentUsername,
            $this->agentPassword,
            $this->applicationName,
        );

        try {
            $pdo->exec(sprintf('SET ROLE "%s"', $resource['role_name']));

            return $callback($pdo, $resource);
        } finally {
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $pdo->exec('RESET ROLE');
                $pdo->exec('DISCARD ALL');
            } catch (Throwable) {
                // Connection is dropped at end of closure regardless.
            }
            $pdo = null;
        }
    }

    private function assertValidIdentifier(string $identifier): void
    {
        try {
            PgsqlIdentifierGuard::assertClusterIdentifier($identifier);
        } catch (InvalidArgumentException) {
            throw StudioConnectionException::invalidIdentifier($identifier);
        }
    }
}
