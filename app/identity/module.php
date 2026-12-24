<?php

declare(strict_types=1);

use App\Identity\Contract\AuthServiceInterface;
use App\Identity\Contract\EmailVerificationServiceInterface;
use App\Identity\Contract\SignupServiceInterface;
use App\Identity\Service\AuthService;
use App\Identity\Service\EmailVerificationService;
use App\Identity\Service\SignupService;

return [
    'bindings' => [
        AuthServiceInterface::class => AuthService::class,
        SignupServiceInterface::class => SignupService::class,
        EmailVerificationServiceInterface::class => EmailVerificationService::class,
    ],
];
