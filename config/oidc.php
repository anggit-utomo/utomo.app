<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'github' => [
        'client_id' => Env::nullableString('GITHUB_CLIENT_ID'),
        'client_secret' => Env::nullableString('GITHUB_CLIENT_SECRET'),
        'redirect_uri' => Env::nullableString('GITHUB_REDIRECT_URI'),
    ],
    'google' => [
        'client_id' => Env::nullableString('GOOGLE_CLIENT_ID'),
        'client_secret' => Env::nullableString('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => Env::nullableString('GOOGLE_REDIRECT_URI'),
    ],
];
