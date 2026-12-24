<?php

declare(strict_types=1);

return [
    'build_directory' => 'build',
    'manifest_path' => 'build/.vite/manifest.json',
    'hot_file' => 'hot',
    'entry' => ['app/ui/resources/js/app.ts'],
    'dev_server' => [
        'url' => 'http://127.0.0.1:5173',
    ],
];
