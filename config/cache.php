<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'default_ttl' => Env::int('CACHE_TTL', 3600, min: 0),
    'prefix' => Env::string('CACHE_PREFIX', 'utomo:cache:'),
    'redis' => [
        'host' => Env::string('REDIS_HOST', '127.0.0.1'),
        'port' => Env::int('REDIS_PORT', 6379, min: 1, max: 65535),
        'database' => Env::int('REDIS_DATABASE', 0, min: 0),
    ],
];
