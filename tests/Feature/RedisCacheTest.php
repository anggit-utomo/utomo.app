<?php

declare(strict_types=1);

use Marko\Cache\Contracts\CacheInterface;
use Marko\Cache\Redis\Driver\RedisCacheDriver;
use Marko\Core\Application;
use Time\Duration;

it('resolves CacheInterface to RedisCacheDriver and round-trips values via Redis', function (): void {
    $previousKey = $_ENV['ENCRYPTION_KEY'] ?? null;
    if ($previousKey === null || $previousKey === '') {
        $_ENV['ENCRYPTION_KEY'] = 'base64:' . base64_encode(random_bytes(32));
        putenv('ENCRYPTION_KEY=' . $_ENV['ENCRYPTION_KEY']);
    }

    try {
        $app = Application::boot(dirname(__DIR__, 2));
        restore_error_handler();
        restore_exception_handler();

        $cache = $app->container->get(CacheInterface::class);
        expect($cache)->toBeInstanceOf(RedisCacheDriver::class);

        $key = 'utomo_phase4_redis_test_' . bin2hex(random_bytes(8));
        $cache->set($key, ['ok' => true], Duration::fromSeconds(60));

        expect($cache->get($key))->toBe(['ok' => true]);

        $cache->delete($key);
        expect($cache->get($key))->toBeNull();
    } finally {
        if ($previousKey === null) {
            unset($_ENV['ENCRYPTION_KEY']);
            putenv('ENCRYPTION_KEY');
        } else {
            $_ENV['ENCRYPTION_KEY'] = $previousKey;
            putenv('ENCRYPTION_KEY=' . $previousKey);
        }
    }
});
