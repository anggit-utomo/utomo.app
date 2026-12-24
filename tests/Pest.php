<?php

declare(strict_types=1);

use Marko\Core\Application;
use Marko\Core\Exceptions\UnsupportedFeatureException;
use Marko\Database\Connection\ConnectionInterface;
use Marko\Database\Connection\StatementInterface;
use Marko\Database\Connection\TransactionInterface;
use Marko\Database\PgSql\Query\PgSqlQueryBuilder;
use Marko\Database\Query\QueryBuilderFactoryInterface;
use Marko\Database\Query\QueryBuilderInterface;

function controlPlanePdo(): PDO
{
    static $booted = false;
    if (!$booted) {
        Application::boot(dirname(__DIR__));
        restore_error_handler();
        restore_exception_handler();
        $booted = true;
    }

    /** @var array{host: string, port: int, database: string, username: string, password: string} $config */
    $config = require dirname(__DIR__) . '/config/database.php';

    return new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s', $config['host'], $config['port'], $config['database']),
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function runInRollback(callable $callback): void
{
    $pdo = controlPlanePdo();
    $pdo->beginTransaction();

    try {
        $callback($pdo);
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

function pdoConnectionAdapter(PDO $pdo): ConnectionInterface&TransactionInterface
{
    return new class($pdo) implements ConnectionInterface, TransactionInterface {
        private int $level = 0;

        public function __construct(private readonly PDO $pdo)
        {
            $this->level = $this->pdo->inTransaction() ? 1 : 0;
        }

        public function connect(): void {}

        public function disconnect(): void {}

        public function isConnected(): bool
        {
            return true;
        }

        public function query(string $sql, array $bindings = []): array
        {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValues($stmt, $bindings);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        public function execute(string $sql, array $bindings = []): int
        {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValues($stmt, $bindings);
            $stmt->execute();

            return $stmt->rowCount();
        }

        /**
         * @param array<mixed> $bindings
         */
        private function bindValues(PDOStatement $stmt, array $bindings): void
        {
            foreach ($bindings as $key => $value) {
                $param = is_int($key) ? $key + 1 : $key;
                $type = match (true) {
                    is_bool($value) => PDO::PARAM_BOOL,
                    is_int($value) => PDO::PARAM_INT,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                };
                $stmt->bindValue($param, $value, $type);
            }
        }

        public function prepare(string $sql): StatementInterface
        {
            throw UnsupportedFeatureException::forDriver(
                feature: 'prepare',
                driver: 'pgsql-test-adapter',
                suggestion: 'Use query() or execute() in feature test adapters.',
            );
        }

        public function lastInsertId(): int
        {
            return (int) $this->pdo->lastInsertId();
        }

        public function driverName(): string
        {
            return 'pgsql';
        }

        public function supportsReturning(): bool
        {
            return true;
        }

        public function quoteIdentifier(string $identifier): string
        {
            return '"' . $identifier . '"';
        }

        public function beginTransaction(): void
        {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $this->level = 1;

                return;
            }

            $this->level++;
            $this->pdo->exec('SAVEPOINT sp_' . $this->level);
        }

        public function commit(): void
        {
            if ($this->level <= 1) {
                $this->pdo->commit();
                $this->level = 0;

                return;
            }

            $this->pdo->exec('RELEASE SAVEPOINT sp_' . $this->level);
            $this->level--;
        }

        public function rollback(): void
        {
            if ($this->level <= 1) {
                $this->pdo->rollBack();
                $this->level = 0;

                return;
            }

            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_' . $this->level);
            $this->level--;
        }

        public function inTransaction(): bool
        {
            return $this->pdo->inTransaction();
        }

        public function transactionLevel(): int
        {
            return $this->level;
        }

        public function transaction(
            callable $callback,
            int $attempts = 1,
            int|Closure|null $backoff = null,
        ): mixed {
            $this->beginTransaction();

            try {
                $result = $callback();
                $this->commit();

                return $result;
            } catch (Throwable $exception) {
                $this->rollback();
                throw $exception;
            }
        }

        public function afterCommit(callable $callback): void
        {
            $callback();
        }

        public function afterRollback(callable $callback): void {}
    };
}

function pdoQueryBuilderFactory(ConnectionInterface $connection): QueryBuilderFactoryInterface
{
    return new class($connection) implements QueryBuilderFactoryInterface {
        public function __construct(private readonly ConnectionInterface $connection) {}

        public function create(): QueryBuilderInterface
        {
            return new PgSqlQueryBuilder($this->connection, $this);
        }
    };
}
