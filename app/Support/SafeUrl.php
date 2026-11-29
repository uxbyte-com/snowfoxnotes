<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Addresses the server itself talks to – the template catalog, the WebDAV
 * folder for backups. Only https: what goes there (packages, whole backups)
 * must not travel in the clear. To try something out, `APP_ENV=local` also
 * lets http through to this very machine.
 */
final class SafeUrl
{
    /** The address when it may be used, else ''. */
    public static function https(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        if (str_starts_with($value, 'https://')) {
            return $value;
        }
        $loopback = in_array(parse_url($value, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true);

        return $loopback && str_starts_with($value, 'http://') && app()->environment('local') ? $value : '';
    }
}
