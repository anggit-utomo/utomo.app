<?php

declare(strict_types=1);

function controlPlanePdo(): PDO
{
    $host = getenv('CONTROL_DB_HOST') ?: '127.0.0.1';
    $port = getenv('CONTROL_DB_PORT') ?: '5433';
    $db = getenv('CONTROL_DB_DATABASE') ?: 'utomo_control';
    $user = getenv('CONTROL_DB_USER') ?: 'utomo_control_admin';
    $pass = getenv('CONTROL_DB_PASSWORD') ?: 'utomo_control_local_password';

    $pdo = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, $port, $db),
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );

    return $pdo;
}
