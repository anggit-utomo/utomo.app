<?php

declare(strict_types=1);

namespace App\Provisioning\Driver;

use App\Provisioning\Contract\ProvisioningDriverInterface;
use App\Provisioning\Exception\ProvisioningException;
use Closure;
use PDO;
use Throwable;

/**
 * PA-D02-02 provisioning driver: dedicated database + least-privilege role per tenant
 * on a shared PostgreSQL 16 cluster.
 */
class SharedClusterPgsqlDriver implements ProvisioningDriverInterface
{
    private const string IDENTIFIER_PATTERN = '/^[a-z][a-z0-9_]{2,62}$/';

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

        $admin = ($this->connectionFactory)($this->adminDatabase, $this->adminUsername, $this->adminPassword);
        $quotedDb = '"' . $dbName . '"';
        $quotedRole = '"' . $roleName . '"';
        $quotedPassword = $admin->quote($password);

        // Least-privilege tenant role (no SUPERUSER, CREATEDB, CREATEROLE, REPLICATION, BYPASSRLS).
        $admin->exec(
            sprintf(
                'CREATE ROLE %s WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD %s',
                $quotedRole,
                $quotedPassword,
            ),
        );

        // CREATE DATABASE cannot run inside a transaction block in PostgreSQL.
        $admin->exec(sprintf('CREATE DATABASE %s OWNER %s', $quotedDb, $quotedRole));
        $admin->exec(sprintf('REVOKE ALL ON DATABASE %s FROM PUBLIC', $quotedDb));
        $admin->exec(sprintf('GRANT CONNECT, TEMPORARY ON DATABASE %s TO %s', $quotedDb, $quotedRole));

        // Revoke PUBLIC privileges on the new database's public schema as well.
        $tenantDbAdmin = ($this->connectionFactory)($dbName, $this->adminUsername, $this->adminPassword);
        $tenantDbAdmin->exec('REVOKE ALL ON SCHEMA public FROM PUBLIC');
        $tenantDbAdmin->exec(sprintf('GRANT USAGE, CREATE ON SCHEMA public TO %s', $quotedRole));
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

    public function deprovision(string $dbName, string $roleName): void
    {
        $this->assertValidIdentifier($dbName);
        $this->assertValidIdentifier($roleName);

        $admin = ($this->connectionFactory)($this->adminDatabase, $this->adminUsername, $this->adminPassword);
        $stmt = $admin->prepare(
            'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = :db_name AND pid <> pg_backend_pid()',
        );
        $stmt->execute(['db_name' => $dbName]);

        $admin->exec(sprintf('DROP DATABASE IF EXISTS "%s"', $dbName));
        $admin->exec(sprintf('DROP ROLE IF EXISTS "%s"', $roleName));
    }

    private function assertValidIdentifier(string $identifier): void
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw ProvisioningException::invalidIdentifier($identifier);
        }
    }
}
