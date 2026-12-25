<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'host' => Env::string('TENANT_ADMIN_DB_HOST', '127.0.0.1'),
    'port' => Env::int('TENANT_ADMIN_DB_PORT', 5434, min: 1, max: 65535),
    'database' => Env::string('TENANT_ADMIN_DB_DATABASE', 'postgres'),
    'username' => Env::string('TENANT_ADMIN_DB_USER', 'utomo_tenant_admin'),
    'password' => Env::string('TENANT_ADMIN_DB_PASSWORD', ''),
    'public_host' => Env::string('PUBLIC_DB_HOST', Env::string('TENANT_ADMIN_DB_HOST', '127.0.0.1')),
    'public_port' => Env::int('PUBLIC_DB_PORT', Env::int('TENANT_ADMIN_DB_PORT', 5434, min: 1, max: 65535), min: 1, max: 65535),
    'public_sslmode' => Env::string('PUBLIC_DB_SSLMODE', 'require'),
];
