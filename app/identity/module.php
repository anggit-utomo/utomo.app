<?php

declare(strict_types=1);

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\EmailVerificationServiceInterface;
use App\Identity\Service\AuthService;
use App\Identity\Service\EmailVerificationService;

return [
    'bindings' => [
        AuthServiceInterface::class => AuthService::class,
        EmailVerificationServiceInterface::class => EmailVerificationService::class,
    ],
];
