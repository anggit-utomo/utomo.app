<?php

declare(strict_types=1);

use Marko\Core\Application;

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
