<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'driver' => 'pgsql',
    'host' => Env::string('CONTROL_DB_HOST', '127.0.0.1'),
    'port' => Env::int('CONTROL_DB_PORT', 5433, min: 1, max: 65535),
    'database' => Env::string('CONTROL_DB_DATABASE', 'utomo_control'),
    'username' => Env::string('CONTROL_DB_USER', 'utomo_control_admin'),
    'password' => Env::string('CONTROL_DB_PASSWORD', ''),
];
