<?php

declare(strict_types=1);

use App\Notifications\Contract\AlertChannelInterface;
use App\Notifications\Service\EmailAlertChannel;

return [
    'bindings' => [
        AlertChannelInterface::class => EmailAlertChannel::class,
    ],
];
