<?php

declare(strict_types=1);

use App\StudioData\Contract\DataBrowserInterface;
use App\StudioData\Service\PgsqlDataBrowser;

return [
    'bindings' => [
        DataBrowserInterface::class => PgsqlDataBrowser::class,
    ],
];
