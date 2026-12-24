<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'url' => Env::string('APP_URL', 'http://127.0.0.1:8000'),
];
