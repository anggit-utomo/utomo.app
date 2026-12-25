<?php

declare(strict_types=1);

namespace App\Provisioning\Driver;

use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Contract\StudioAgentAccessInterface;
use App\Provisioning\Exception\ProvisioningException;
use App\Provisioning\Support\PgsqlIdentifierGuard;
use Closure;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * PA-D02-02 provisioning driver: dedicated database + least-privilege role per tenant
 * on a shared PostgreSQL 16 cluster.
 */
class SharedClusterPgsqlDriver implements ProvisioningDriverInterface, StudioAgentAccessInterface
{
    /**
     * @param Closure(string $database, string $username, string $password): PDO $connectionFactory
     */
    public function __construct(
        private readonly string $adminDatabase,
        private readonly string $adminUsername,
        private readonly string $adminPassword,
        private readonly Closure $connectionFactory,
    ) {}

    public function provision(string $dbName, string $roleName, string $password): void
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        $quotedDb = $this->quoteIdentifier($dbName);
        $quotedRole = $this->quoteIdentifier($roleName);
        $roleCreated = false;
        $dbCreated = false;

        try {
            $admin = $this->adminConnection();
            $quotedPassword = $admin->quote($password);

            // Least-privilege tenant role (no SUPERUSER, CREATEDB, CREATEROLE, REPLICATION, BYPASSRLS).
            $admin->exec(
                sprintf(
                    'CREATE ROLE %s WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD %s',
                    $quotedRole,
                    $quotedPassword,
                ),
            );
            $roleCreated = true;

            // CREATE DATABASE cannot run inside a transaction block in PostgreSQL.
            $admin->exec(sprintf('CREATE DATABASE %s OWNER %s', $quotedDb, $quotedRole));
            $dbCreated = true;

            $admin->exec(sprintf('REVOKE ALL ON DATABASE %s FROM PUBLIC', $quotedDb));
            $admin->exec(sprintf('GRANT CONNECT, TEMPORARY ON DATABASE %s TO %s', $quotedDb, $quotedRole));

            // Revoke PUBLIC privileges on the new database's public schema as well.
            $tenantDbAdmin = ($this->connectionFactory)($dbName, $this->adminUsername, $this->adminPassword);
            $tenantDbAdmin->exec('REVOKE ALL ON SCHEMA public FROM PUBLIC');
            $tenantDbAdmin->exec(sprintf('GRANT USAGE, CREATE ON SCHEMA public TO %s', $quotedRole));
        } catch (Throwable $exception) {
            if ($dbCreated || $roleCreated) {
                $this->bestEffortCleanup($dbName, $roleName, $dbCreated, $roleCreated);
            }

            throw ProvisioningException::driverFailure(
                operation: 'provision',
                sanitizedContext: $this->redactSecret($exception->getMessage(), $password),
            );
        }
    }

    public function verifyConnectivity(string $dbName, string $roleName, string $password): bool
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        try {
            $pdo = ($this->connectionFactory)($dbName, $roleName, $password);
            $result = $pdo->query('SELECT 1 AS ok');

            return $result !== false && (int) $result->fetchColumn() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function rotatePassword(string $roleName, string $newPassword): void
    {
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();
            $admin->exec(sprintf(
                'ALTER ROLE %s WITH PASSWORD %s',
                $this->quoteIdentifier($roleName),
                $admin->quote($newPassword),
            ));
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure(
                operation: 'rotate_password',
                sanitizedContext: $this->redactSecret($exception->getMessage(), $newPassword),
            );
        }
    }

    public function terminateActiveSessions(string $dbName, string $roleName): int
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();
            $stmt = $admin->prepare(
                'SELECT COUNT(*) FROM ('
                . 'SELECT pg_terminate_backend(pid) AS terminated FROM pg_stat_activity '
                . 'WHERE datname = :db_name AND usename = :role_name AND pid <> pg_backend_pid()'
                . ') t WHERE t.terminated = true',
            );
            $stmt->execute([
                'db_name' => $dbName,
                'role_name' => $roleName,
            ]);

            return (int) $stmt->fetchColumn();
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('terminate_sessions', $exception);
        }
    }

    public function countActiveSessions(string $dbName, string $roleName): int
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();
            $stmt = $admin->prepare(
                'SELECT COUNT(*) FROM pg_stat_activity '
                . 'WHERE datname = :db_name AND usename = :role_name AND pid <> pg_backend_pid()',
            );
            $stmt->execute([
                'db_name' => $dbName,
                'role_name' => $roleName,
            ]);

            return (int) $stmt->fetchColumn();
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('count_sessions', $exception);
        }
    }

    public function setLoginEnabled(string $roleName, bool $enabled): void
    {
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();
            $clause = $enabled ? 'LOGIN' : 'NOLOGIN';
            $admin->exec(sprintf('ALTER ROLE %s WITH %s', $this->quoteIdentifier($roleName), $clause));
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('set_login_enabled', $exception);
        }
    }

    /**
     * @return array{database_exists: bool, role_exists: bool}
     */
    public function resourceExistsInCatalog(string $dbName, string $roleName): array
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();

            $dbStmt = $admin->prepare('SELECT 1 FROM pg_database WHERE datname = :db_name LIMIT 1');
            $dbStmt->execute(['db_name' => $dbName]);
            $dbExists = $dbStmt->fetchColumn() !== false;

            $roleStmt = $admin->prepare('SELECT 1 FROM pg_roles WHERE rolname = :role_name LIMIT 1');
            $roleStmt->execute(['role_name' => $roleName]);
            $roleExists = $roleStmt->fetchColumn() !== false;

            return [
                'database_exists' => $dbExists,
                'role_exists' => $roleExists,
            ];
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('catalog_check', $exception);
        }
    }

    public function deprovision(string $dbName, string $roleName): void
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        try {
            $admin = $this->adminConnection();
            $stmt = $admin->prepare(
                'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = :db_name AND pid <> pg_backend_pid()',
            );
            $stmt->execute(['db_name' => $dbName]);

            $admin->exec(sprintf('DROP DATABASE IF EXISTS %s', $this->quoteIdentifier($dbName)));
            $admin->exec(sprintf('DROP ROLE IF EXISTS %s', $this->quoteIdentifier($roleName)));
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('deprovision', $exception);
        }
    }

    public function ensureStudioAgentRole(string $agentRole, string $agentPassword): void
    {
        $this->assertValidIdentifier($agentRole);

        try {
            $admin = $this->adminConnection();
            $quotedAgent = $this->quoteIdentifier($agentRole);
            $quotedPassword = $admin->quote($agentPassword);

            $existsStmt = $admin->prepare('SELECT 1 FROM pg_roles WHERE rolname = :role_name LIMIT 1');
            $existsStmt->execute(['role_name' => $agentRole]);
            $exists = $existsStmt->fetchColumn() !== false;

            if (!$exists) {
                $admin->exec(
                    sprintf(
                        'CREATE ROLE %s WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %s',
                        $quotedAgent,
                        $quotedPassword,
                    ),
                );

                return;
            }

            $admin->exec(
                sprintf(
                    'ALTER ROLE %s WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %s',
                    $quotedAgent,
                    $quotedPassword,
                ),
            );
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure(
                operation: 'ensure_studio_agent_role',
                sanitizedContext: $this->redactSecret($exception->getMessage(), $agentPassword),
            );
        }
    }

    public function grantStudioAgent(string $dbName, string $tenantRole, string $agentRole): void
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($tenantRole);
        $this->assertValidIdentifier($agentRole);

        try {
            $admin = $this->adminConnection();
            $admin->exec(sprintf('GRANT CONNECT ON DATABASE %s TO %s', $this->quoteIdentifier($dbName), $this->quoteIdentifier($agentRole)));
            $admin->exec(sprintf('GRANT %s TO %s', $this->quoteIdentifier($tenantRole), $this->quoteIdentifier($agentRole)));
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('grant_studio_agent', $exception);
        }
    }

    public function revokeStudioAgent(string $dbName, string $tenantRole, string $agentRole): void
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($tenantRole);
        $this->assertValidIdentifier($agentRole);

        try {
            $admin = $this->adminConnection();
            $admin->exec(sprintf('REVOKE %s FROM %s', $this->quoteIdentifier($tenantRole), $this->quoteIdentifier($agentRole)));
            $admin->exec(sprintf('REVOKE CONNECT ON DATABASE %s FROM %s', $this->quoteIdentifier($dbName), $this->quoteIdentifier($agentRole)));
        } catch (Throwable $exception) {
            throw ProvisioningException::driverFailure('revoke_studio_agent', $exception);
        }
    }

    private function bestEffortCleanup(string $dbName, string $roleName, bool $dropDb, bool $dropRole): void
    {
        try {
            $admin = $this->adminConnection();
            if ($dropDb) {
                $stmt = $admin->prepare(
                    'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = :db_name AND pid <> pg_backend_pid()',
                );
                $stmt->execute(['db_name' => $dbName]);
                $admin->exec(sprintf('DROP DATABASE IF EXISTS %s', $this->quoteIdentifier($dbName)));
            }
            if ($dropRole) {
                $admin->exec(sprintf('DROP ROLE IF EXISTS %s', $this->quoteIdentifier($roleName)));
            }
        } catch (Throwable) {
            // Preserve the original provisioning failure.
        }
    }

    private function adminConnection(): PDO
    {
        return ($this->connectionFactory)($this->adminDatabase, $this->adminUsername, $this->adminPassword);
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '"' . $identifier . '"';
    }

    private function redactSecret(string $message, string $secret): string
    {
        if ($secret === '') {
            return $message;
        }

        return str_replace($secret, '[REDACTED]', $message);
    }

    private function assertValidIdentifier(string $identifier): void
    {
        try {
            PgsqlIdentifierGuard::assertClusterIdentifier($identifier);
        } catch (InvalidArgumentException) {
            throw ProvisioningException::invalidIdentifier($identifier);
        }
    }
}
