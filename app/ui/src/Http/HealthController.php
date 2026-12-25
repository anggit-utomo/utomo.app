<?php

declare(strict_types=1);

namespace App\Ui\Http;

use App\Ui\Http\Middleware\SecurityHeadersMiddleware;
use Marko\Routing\Attributes\Get;
use Marko\Routing\Attributes\Middleware;
use Marko\Routing\Http\Response;

#[Middleware(SecurityHeadersMiddleware::class)]
class HealthController
{
    #[Get('/healthz', name: 'healthz')]
    public function check(): Response
    {
        return Response::json(['status' => 'ok']);
    }
}
