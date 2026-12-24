<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'from' => [
        'address' => Env::string('MAIL_FROM_ADDRESS', 'no-reply@utomo.app'),
        'name' => Env::string('MAIL_FROM_NAME', 'utomo.app'),
    ],
    'smtp' => [
        'host' => Env::string('MAIL_HOST', '127.0.0.1'),
        'port' => Env::int('MAIL_PORT', 1025),
        'encryption' => Env::string('MAIL_ENCRYPTION', 'none'),
        'username' => Env::string('MAIL_USERNAME', '') !== '' ? Env::string('MAIL_USERNAME') : null,
        'password' => Env::string('MAIL_PASSWORD', '') !== '' ? Env::string('MAIL_PASSWORD') : null,
        'timeout' => Env::int('MAIL_TIMEOUT', 10),
        'auth_mode' => Env::string('MAIL_AUTH_MODE', 'plain'),
    ],
];
