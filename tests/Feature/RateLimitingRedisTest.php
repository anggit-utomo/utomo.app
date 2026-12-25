<?php

declare(strict_types=1);

use App\Ui\Http\AuthController;
use Marko\Cache\Contracts\CacheInterface;
use Marko\Cache\Redis\Driver\RedisCacheDriver;
use Marko\Core\Application;
use Marko\RateLimiter\Middleware\RateLimitMiddleware;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;

it('backs RateLimitMiddleware with Redis and returns 429 with Retry-After without calling the handler', function (): void {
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

        $middleware = $app->container->get(RateLimitMiddleware::class);
        $ip = '198.51.100.' . random_int(1, 250);
        $request = new Request(
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/register',
                'REMOTE_ADDR' => $ip,
            ],
            controller: AuthController::class,
            action: 'register',
        );

        $handlerCalls = 0;
        for ($i = 0; $i < 5; $i++) {
            $res = $middleware->handle($request, function () use (&$handlerCalls): Response {
                $handlerCalls++;

                return Response::json(['ok' => true]);
            });
            expect($res->statusCode())->toBe(200);
        }

        $blocked = $middleware->handle($request, function () use (&$handlerCalls): Response {
            $handlerCalls++;

            return Response::json(['ok' => true]);
        });

        expect($blocked->statusCode())->toBe(429);
        expect($blocked->headers())->toHaveKey('Retry-After');
        expect($handlerCalls)->toBe(5);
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
