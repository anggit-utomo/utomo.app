<?php

declare(strict_types=1);

use App\StudioSchema\Contract\SchemaManagerInterface;
use App\StudioSchema\Service\PgsqlSchemaManager;

return [
    'bindings' => [
        SchemaManagerInterface::class => PgsqlSchemaManager::class,
    ],
];
