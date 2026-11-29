<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Short, sortable ids: prefix + timestamp (base 36) + random part.
 *
 * The same shape as in the old app (`createId` in lib/id.ts), so imported
 * backups and ids handed out offline fit side by side.
 */
final class Ids
{
    public static function make(string $prefix = ''): string
    {
        $time = base_convert((string) (int) floor(microtime(true) * 1000), 10, 36);
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $random = '';
        for ($i = 0; $i < 6; $i++) {
            $random .= $alphabet[random_int(0, 35)];
        }

        return $prefix.$time.$random;
    }

    /**
     * Only what we hand out ourselves – no path, no dots, no slashes. Takes
     * anything, as ids arrive from requests and old backups.
     *
     * @phpstan-assert-if-true non-empty-string $id
     */
    public static function valid(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id) === 1;
    }
}
