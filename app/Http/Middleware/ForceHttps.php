<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only HTTPS once HTTPS works: plain-HTTP visits are redirected, and browsers
 * are told to stay on HTTPS (HSTS) – so a session cookie never travels in clear.
 *
 * The redirect only starts after the app has seen a request it recognised as
 * HTTPS. Some webspace terminates TLS in front of PHP without saying so; there
 * every request looks like HTTP, and a blind redirect would loop forever with
 * no way back in but FTP. Such an instance simply never sees HTTPS and is left
 * alone (check.php and the settings warn about it). `NOTES_FORCE_HTTPS=false`
 * switches all of this off.
 */
final class ForceHttps
{
    private const SEEN = 'notes:https-seen';

    /** One year – the usual value; no includeSubDomains, other sites may live on the same domain. */
    private const HSTS = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('notes.force_https') || ! app()->isProduction()) {
            return $next($request);
        }
        if (! $request->isSecure()) {
            if (Cache::get(self::SEEN) === true && $request->isMethodSafe()) {
                return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
            }

            return $next($request);
        }
        if (Cache::get(self::SEEN) !== true) {
            Cache::forever(self::SEEN, true);
        }
        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', self::HSTS);

        return $response;
    }
}
