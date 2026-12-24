<?php

declare(strict_types=1);

use App\Ui\Contract\UiViewModelBuilderInterface;
use App\Ui\Service\UiViewModelBuilder;

return [
    'bindings' => [
        UiViewModelBuilderInterface::class => UiViewModelBuilder::class,
    ],
];
