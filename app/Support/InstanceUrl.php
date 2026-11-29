<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\URL;

/**
 * The address of this instance for links that leave the page – in mails above
 * all. A link to reset a password carries its token; built from the request,
 * a forged Host header would send that token to someone else's server.
 *
 * So these links use APP_URL when it is set. Without it (an install from the
 * package that never got one) they fall back to the request – then the web
 * server's own host check is all there is, and the README asks for APP_URL.
 */
final class InstanceUrl
{
    /** Laravel's default when APP_URL is missing – no real address. */
    private const UNSET = 'http://localhost';

    /** APP_URL without a trailing slash – null when it is not set. */
    public static function configured(): ?string
    {
        $url = rtrim(trim((string) config('app.url')), '/');
        if ($url === '' || $url === self::UNSET) {
            return null;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return in_array($scheme, ['http', 'https'], true) && is_string(parse_url($url, PHP_URL_HOST)) ? $url : null;
    }

    /**
     * Runs `$build` with every URL rooted at APP_URL.
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function during(Closure $build): mixed
    {
        $root = self::configured();
        if ($root === null) {
            return $build();
        }
        URL::forceRootUrl($root);
        // Laravel keeps the request's scheme even on a forced root – the address says which one.
        URL::forceScheme((string) parse_url($root, PHP_URL_SCHEME));
        try {
            return $build();
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }
}
