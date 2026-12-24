<?php

declare(strict_types=1);

use Marko\Config\Env;

return [
    'key_version' => Env::string('BACKUP_KEY_VERSION', 'v1'),
    'encryption_key' => Env::string('BACKUP_ENCRYPTION_KEY', ''),
    's3_prefix' => Env::string('BACKUP_S3_PREFIX', 'backups'),
];
