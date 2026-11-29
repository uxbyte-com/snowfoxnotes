<?php

declare(strict_types=1);

namespace App\Services\Update;

use RuntimeException;
use Throwable;

/**
 * The actual swap of the program files – by renaming, directory by directory.
 * That is fast and never hits half a file.
 *
 * Runs at the end of the request while the program files underneath change,
 * so it uses plain PHP only – no Laravel, no autoloading. Instantiate it
 * before scheduling: then the class is loaded from the old version already.
 */
final readonly class ReleaseSwap
{
    public const DIRECTORIES = ['app', 'bootstrap', 'config', 'lang', 'public', 'resources', 'routes', 'vendor', 'database/migrations', 'database/factories', 'database/seeders'];

    /** Single files in the root or in database/. */
    public const FILES = ['artisan', 'composer.json', 'composer.lock', '.htaccess', '.env.example', 'README.md', 'LICENSE', 'UPDATE.txt', 'database/.htaccess', 'database/.gitignore'];

    /**
     * @param  string  $base  the app root
     * @param  list<string>  $resultFiles  where the outcome is written for the next request – under every
     *                                     name a release may read it from (a rollback can bring back an older one)
     */
    public function __construct(private string $base, private array $resultFiles) {}

    /**
     * Moves the files of `$from` into the app and parks the current ones in
     * `$parkAt`. On failure everything swapped so far goes back.
     *
     * @param  array{version:string, built:string, files:int}  $current  info about the version being replaced
     * @param  array{operation:string, label:string}  $operation  written into the result file
     */
    public function swap(string $from, string $parkAt, array $current, array $operation): void
    {
        $done = [];
        try {
            self::removeTree($parkAt);
            mkdir($parkAt, 0775, true);
            mkdir($parkAt.'/database', 0775, true);
            foreach ([...self::DIRECTORIES, ...self::FILES] as $entry) {
                $source = $from.'/'.$entry;
                if (! file_exists($source)) {
                    continue;
                }
                $target = $this->base.'/'.$entry;
                if (file_exists($target) && ! @rename($target, $parkAt.'/'.$entry)) {
                    throw new RuntimeException('Lässt sich nicht beiseitelegen: '.$entry);
                }
                if (! @rename($source, $target)) {
                    // Put the old state back at once so the app keeps running.
                    if (file_exists($parkAt.'/'.$entry)) {
                        @rename($parkAt.'/'.$entry, $target);
                    }
                    throw new RuntimeException('Lässt sich nicht einsetzen: '.$entry);
                }
                $done[] = $entry;
            }
            file_put_contents($parkAt.'.json', json_encode($current));
            self::removeTree($from);
            @unlink($from.'.json');
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            $this->writeResult(['ok' => true] + $operation);
        } catch (Throwable $error) {
            // Put back what was swapped already.
            foreach (array_reverse($done) as $entry) {
                @rename($this->base.'/'.$entry, $from.'/'.$entry);
                @rename($parkAt.'/'.$entry, $this->base.'/'.$entry);
            }
            $this->writeResult(['ok' => false, 'error' => $error->getMessage()] + $operation);
        }
    }

    /** Deletes recursively without Laravel – usable during the swap too. */
    public static function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (! is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($path.'/'.$entry);
            }
        }
        @rmdir($path);
    }

    /** @param  array<string, mixed>  $result */
    private function writeResult(array $result): void
    {
        $json = json_encode($result + ['at' => time()]);
        foreach ($this->resultFiles as $file) {
            file_put_contents($file, $json);
        }
    }
}
