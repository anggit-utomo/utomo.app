<?php

declare(strict_types=1);

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Service\AuthService;

return [
    'bindings' => [
        AuthServiceInterface::class => AuthService::class,
    ],
];
