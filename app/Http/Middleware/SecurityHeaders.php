<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers every page carries.
 *
 * Without them a foreign site could show the app invisibly in a frame and
 * trick a signed-in admin into clicking "remove account" (clickjacking).
 * Framing by the app itself stays allowed. A full Content-Security-Policy is
 * deliberately not here: Alpine evaluates expressions and would need its CSP
 * build first.
 */
final class SecurityHeaders
{
    private const HEADERS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
