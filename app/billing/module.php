<?php

declare(strict_types=1);

use App\Billing\Contract\Founding50AllocatorInterface;
use App\Billing\Service\Founding50Allocator;

return [
    'bindings' => [
        Founding50AllocatorInterface::class => Founding50Allocator::class,
    ],
];
