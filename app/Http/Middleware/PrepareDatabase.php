<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the database up by itself on the first request – and migrates it after
 * an update.
 *
 * Webspace via FTP often has no command line, so no `php artisan migrate`
 * either. Instead a small file remembers which state of the migrations the
 * database matches. If that differs – freshly uploaded or a new version – the
 * migrations run here, once. Afterwards the check costs one file read per
 * request. (The marker of earlier releases had a German name; it is simply
 * not found, which triggers one harmless, idempotent migrate run.)
 */
final class PrepareDatabase
{
    private const MARKER = 'app/database-stamp';

    private const LOCK = 'app/database.lock';

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests() || config('database.default') !== 'sqlite') {
            return $next($request);
        }
        $stamp = $this->stamp();
        if (! $this->isCurrent($stamp)) {
            $this->migrate($stamp);
        }

        return $next($request);
    }

    /** Fingerprint of the migrations: the names suffice, they never change afterwards. */
    private function stamp(): string
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        return md5(implode('|', array_map(basename(...), $files)));
    }

    private function isCurrent(string $stamp): bool
    {
        $marker = storage_path(self::MARKER);

        return is_file($marker) && trim((string) file_get_contents($marker)) === $stamp;
    }

    private function migrate(string $stamp): void
    {
        $this->ensureDatabaseFile();
        // Two simultaneous first requests should not both migrate.
        $lock = fopen(storage_path(self::LOCK), 'c');
        if ($lock === false) {
            return;
        }
        if (! flock($lock, LOCK_EX)) {
            fclose($lock);

            return;
        }
        try {
            if (! $this->isCurrent($stamp)) {
                Artisan::call('migrate', ['--force' => true]);
                file_put_contents(storage_path(self::MARKER), $stamp);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function ensureDatabaseFile(): void
    {
        $database = (string) config('database.connections.sqlite.database');
        if ($database === ':memory:' || is_file($database)) {
            return;
        }
        $directory = dirname($database);
        if (! is_dir($directory) || ! is_writable($directory)) {
            abort(500, 'Das Verzeichnis '.$directory.' ist nicht beschreibbar. Rechte auf 775 setzen (siehe check.php).');
        }
        touch($database);
    }
}
