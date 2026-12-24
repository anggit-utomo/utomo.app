<?php

declare(strict_types=1);

use App\Audit\Contract\AuditLoggerInterface;
use App\Audit\Service\AuditLogger;

return [
    'bindings' => [
        AuditLoggerInterface::class => AuditLogger::class,
    ],
];
