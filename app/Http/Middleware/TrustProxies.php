<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;
use Illuminate\Http\Request;

/**
 * What a server in front of Snowfox may tell it. Web hosting often puts one
 * there, and only through its headers does the app learn that the visitor
 * came over HTTPS – so protocol, port and path prefix are taken from anyone.
 *
 * The visitor's own address is not: every client can send X-Forwarded-For,
 * and the brakes on signing in, on "forgot password" and on OAuth count per
 * address – a made-up one each time would slip past them. It is believed only
 * from the proxies named in NOTES_TRUSTED_PROXIES (addresses or ranges, comma
 * separated – Cloudflare, an own reverse proxy). The host is never taken from
 * a header: a forged one would end up in links (App\Support\InstanceUrl).
 */
final class TrustProxies extends BaseTrustProxies
{
    private const ALWAYS = Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PREFIX;

    /** @return list<string>|string */
    protected function proxies(): array|string
    {
        $named = self::named();

        return $named === [] ? '*' : $named;
    }

    protected function headers(): int
    {
        return self::named() === [] ? self::ALWAYS : self::ALWAYS | Request::HEADER_X_FORWARDED_FOR;
    }

    /** @return list<string> the proxies NOTES_TRUSTED_PROXIES names */
    private static function named(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('notes.trusted_proxies')))));
    }
}
