<?php

declare(strict_types=1);

use App\StudioExplorer\Contract\SchemaExplorerInterface;
use App\StudioExplorer\Service\PgsqlSchemaExplorer;

return [
    'bindings' => [
        SchemaExplorerInterface::class => PgsqlSchemaExplorer::class,
    ],
];
