<?php

declare(strict_types=1);

namespace App\Ui\Http;

use Marko\Routing\Attributes\Get;
use Marko\Routing\Http\Response;

class HealthController
{
    #[Get('/healthz', name: 'healthz')]
    public function check(): Response
    {
        return Response::json(['status' => 'ok']);
    }
}
