<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TrustedApplicationHost
{
    public function handle(Request $request, Closure $next): Response
    {
        // Also enforce this in local mode. Ignore caller-supplied forwarding headers.
        $host = strtolower((string) parse_url(config('app.url'), PHP_URL_HOST));
        if (! in_array($request->getHost(), [$host, 'localhost', '127.0.0.1', '[::1]'], true)) {
            return new Response('Servidor no permitido.', 400);
        }

        return $next($request);
    }
}
