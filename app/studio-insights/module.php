<?php

declare(strict_types=1);

use App\StudioInsights\Contract\InsightsReaderInterface;
use App\StudioInsights\Service\PgsqlInsightsReader;

return [
    'bindings' => [
        InsightsReaderInterface::class => PgsqlInsightsReader::class,
    ],
];
