<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * The encryption key of an instance whose .env brings none – as a published
 * release package does, so that no two instances share one.
 *
 * Made on the first request and kept in storage/, which updates never touch.
 * It encrypts sessions, API keys, the SMTP password and two-factor secrets:
 * whoever moves the instance takes the file along.
 */
final class InstanceKey
{
    public static function path(): string
    {
        return storage_path('app/instance-key');
    }

    /** The key from the file – made first if there is none yet. */
    public static function load(string $path): string
    {
        $key = self::read($path);
        if ($key !== null) {
            return $key;
        }
        // 'x' creates or fails: of two first requests at once, one writes and the other reads.
        $handle = @fopen($path, 'x');
        if ($handle === false) {
            return self::read($path) ?? throw new RuntimeException('Der Schlüssel der Instanz lässt sich nicht anlegen: '.dirname($path).' ist nicht beschreibbar (siehe check.php).');
        }
        $key = 'base64:'.base64_encode(random_bytes(32));
        fwrite($handle, $key);
        fclose($handle);
        @chmod($path, 0600);

        return $key;
    }

    private static function read(string $path): ?string
    {
        // Retried briefly: the other request may have created the file but not yet written it.
        for ($try = 0; $try < 20; $try++) {
            $key = is_file($path) ? trim((string) file_get_contents($path)) : null;
            if ($key === null) {
                return null;
            }
            if ($key !== '') {
                return $key;
            }
            usleep(50_000);
        }

        return null;
    }
}
