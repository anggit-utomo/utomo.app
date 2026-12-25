<?php

declare(strict_types=1);

namespace App\Ui\Http\Middleware;

use Marko\Inertia\Inertia;
use Marko\Routing\Http\Request;
use Marko\Routing\Http\Response;
use Marko\Routing\Middleware\MiddlewareInterface;
use Marko\Session\Contracts\SessionInterface;

class CsrfMiddleware implements MiddlewareInterface
{
    public const string SESSION_KEY = '_csrf_token';

    public const string HEADER_NAME = 'X-CSRF-Token';

    public const string BODY_FIELD = '_csrf';

    /** @var list<string> */
    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly SessionInterface $session,
        private readonly ?Inertia $inertia = null,
    ) {}

    public function handle(
        Request $request,
        callable $next,
    ): Response {
        $token = $this->ensureToken();
        $this->inertia?->share('csrfToken', $token);

        if (!in_array(strtoupper($request->method()), self::SAFE_METHODS, true)) {
            $candidate = $this->extractCandidateToken($request);
            if ($candidate === null || !hash_equals($token, $candidate)) {
                return Response::json([
                    'error' => 'Invalid or missing CSRF token.',
                ], 419);
            }
        }

        return $next($request);
    }

    private function ensureToken(): string
    {
        $existing = $this->session->get(self::SESSION_KEY);
        if (is_string($existing) && strlen($existing) >= 32) {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $this->session->set(self::SESSION_KEY, $token);

        return $token;
    }

    private function extractCandidateToken(Request $request): ?string
    {
        $header = $request->header(self::HEADER_NAME);
        if (is_string($header) && $header !== '') {
            return $header;
        }

        $body = $request->input(self::BODY_FIELD);
        if (is_string($body) && $body !== '') {
            return $body;
        }

        return null;
    }
}
