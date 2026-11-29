<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Exceptions\ImportRejected;
use ZipArchive;

/**
 * The files of an export, read straight from its ZIP.
 *
 * Exports come in various shapes; what they have in common is smoothed out here:
 * - a large Notion workspace arrives as a ZIP of ZIPs – the parts are unpacked
 *   once into the import's working directory and read as one;
 * - a single folder around everything ("My Vault/…") is dropped;
 * - what only the exporting system needs (.obsidian/, __MACOSX/, .DS_Store) is left out;
 * - names that are not UTF-8 (ZIPs from older Windows tools) are read as DOS code page 850 –
 *   for umlauts the same as the CP437 those tools write, and the one mbstring knows.
 */
final class ImportArchive
{
    /** Never part of the content. */
    private const SKIP = '#(^|/)(__MACOSX|\.obsidian|\.trash|\.git)(/|$)|(^|/)(\.DS_Store|Thumbs\.db|desktop\.ini)$#i';

    /** @var list<ZipArchive> */
    private array $zips = [];

    /** @var array<string, array{0:int, 1:int}> path => [archive, entry index] */
    private array $entries = [];

    private function __construct() {}

    public static function open(string $package, string $workDir): self
    {
        $archive = new self;
        $outer = self::zip($package);
        $parts = self::innerZips($outer);
        if ($parts === []) {
            $archive->zips[] = $outer;
        } else {
            // A ZIP of ZIPs: each part once onto disk, then read like one archive.
            $dir = $workDir.'/parts';
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
                foreach ($parts as $n => $index) {
                    $stream = $outer->getStream((string) $outer->getNameIndex($index));
                    if ($stream === false) {
                        throw new ImportRejected(__('Das Archiv lässt sich nicht öffnen.'));
                    }
                    $target = fopen($dir.'/'.$n.'.zip', 'wb');
                    stream_copy_to_stream($stream, $target ?: throw new ImportRejected(__('Das Archiv lässt sich nicht öffnen.')));
                    fclose($target);
                    fclose($stream);
                }
            }
            $outer->close();
            foreach (glob($dir.'/*.zip') ?: [] as $part) {
                $archive->zips[] = self::zip($part);
            }
        }
        $archive->index();

        return $archive;
    }

    /** @return list<string> every file, in a stable order */
    public function paths(): array
    {
        return array_keys($this->entries);
    }

    public function has(string $path): bool
    {
        return isset($this->entries[$path]);
    }

    public function read(string $path): string
    {
        [$zip, $index] = $this->entries[$path] ?? throw new ImportRejected(__('„:name“ fehlt im Archiv.', ['name' => $path]));
        $bytes = $this->zips[$zip]->getFromIndex($index);

        return is_string($bytes) ? $bytes : throw new ImportRejected(__('„:name“ lässt sich nicht lesen.', ['name' => $path]));
    }

    /** @return resource */
    public function stream(string $path)
    {
        [$zip, $index] = $this->entries[$path] ?? throw new ImportRejected(__('„:name“ fehlt im Archiv.', ['name' => $path]));
        $stream = $this->zips[$zip]->getStream((string) $this->zips[$zip]->getNameIndex($index));

        return $stream !== false ? $stream : throw new ImportRejected(__('„:name“ lässt sich nicht lesen.', ['name' => $path]));
    }

    public function size(string $path): int
    {
        [$zip, $index] = $this->entries[$path] ?? [0, -1];
        $stat = $index >= 0 ? $this->zips[$zip]->statIndex($index) : false;

        return is_array($stat) ? (int) $stat['size'] : 0;
    }

    /** Unix time the file was last changed, as the ZIP noted it. */
    public function modifiedAt(string $path): ?int
    {
        [$zip, $index] = $this->entries[$path] ?? [0, -1];
        $stat = $index >= 0 ? $this->zips[$zip]->statIndex($index) : false;

        return is_array($stat) && $stat['mtime'] > 0 ? $stat['mtime'] : null;
    }

    public function close(): void
    {
        foreach ($this->zips as $zip) {
            $zip->close();
        }
        $this->zips = [];
    }

    private static function zip(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportRejected(__('Das Archiv lässt sich nicht öffnen.'));
        }

        return $zip;
    }

    /** @return list<int> entry indexes when the archive holds nothing but ZIPs */
    private static function innerZips(ZipArchive $zip): array
    {
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = self::utf8((string) $zip->getNameIndex($i));
            if (str_ends_with($name, '/') || preg_match(self::SKIP, $name) === 1) {
                continue;
            }
            if (! str_ends_with(strtolower($name), '.zip')) {
                return [];
            }
            $parts[] = $i;
        }

        return $parts;
    }

    private function index(): void
    {
        $paths = [];
        foreach ($this->zips as $z => $zip) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', self::utf8((string) $zip->getNameIndex($i)));
                if (str_ends_with($name, '/') || preg_match(self::SKIP, $name) === 1 || str_contains('/'.$name.'/', '/../')) {
                    continue;
                }
                $paths[ltrim($name, '/')] = [$z, $i];
            }
        }
        // One folder around everything is the export's wrapping, not part of the content.
        $first = array_key_first($paths);
        if ($first !== null && str_contains($first, '/')) {
            $root = strstr($first, '/', true).'/';
            if (array_filter(array_keys($paths), fn (string $path): bool => ! str_starts_with($path, $root)) === []) {
                $paths = array_combine(array_map(fn (string $path): string => substr($path, strlen($root)), array_keys($paths)), $paths);
            }
        }
        ksort($paths, SORT_NATURAL | SORT_FLAG_CASE);
        $this->entries = $paths;
    }

    private static function utf8(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8') ? $name : (string) mb_convert_encoding($name, 'UTF-8', 'CP850');
    }
}
