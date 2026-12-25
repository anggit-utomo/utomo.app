<?php

declare(strict_types=1);

use App\StudioSql\Contract\SqlWorkspaceInterface;
use App\StudioSql\Service\PgsqlSqlWorkspace;

return [
    'bindings' => [
        SqlWorkspaceInterface::class => PgsqlSqlWorkspace::class,
    ],
];
