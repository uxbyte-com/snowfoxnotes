<?php

declare(strict_types=1);

use App\Services\Update\ReleaseSwap;

/*
 * The swap runs on a throwaway directory tree: an installed app, a staged
 * release and a place to park the replaced files.
 */

/** @param  array<string, string>  $files  content by relative path */
function writeTree(string $root, array $files): void
{
    foreach ($files as $path => $content) {
        @mkdir(dirname($root.'/'.$path), 0775, true);
        file_put_contents($root.'/'.$path, $content);
    }
}

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/release-swap-'.bin2hex(random_bytes(4));
    $this->base = $this->root.'/app-root';
    $this->staged = $this->root.'/staged';
    $this->parked = $this->root.'/previous';
    $this->result = $this->root.'/result.json';

    writeTree($this->base, ['app/Old.php' => 'old', 'config/app.php' => 'old config', 'artisan' => 'old artisan', '.env' => 'secret']);
    writeTree($this->staged, ['app/New.php' => 'new', 'config/app.php' => 'new config', 'artisan' => 'new artisan']);
    $this->swap = new ReleaseSwap($this->base, [$this->result, $this->root.'/ergebnis.json']);
    $this->current = ['version' => 'v1', 'built' => '2026-10-01T00:00:00+00:00', 'files' => 3];
    $this->operation = ['operation' => 'apply', 'label' => 'v2'];
});

afterEach(function (): void {
    @chmod($this->base.'/config', 0775);
    ReleaseSwap::removeTree($this->root);
});

it('ships and swaps every directory the app reads at runtime', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 2).'/scripts/build-release.sh');
    preg_match('/^INCLUDE=\((.*?)^\)/ms', $script, $match);
    $included = preg_split('/\s+/', trim($match[1] ?? ''), flags: PREG_SPLIT_NO_EMPTY) ?: [];

    // Everything under resources/ but the sources Vite builds into public/.
    $resources = array_map(fn (string $dir): string => 'resources/'.basename($dir), glob(dirname(__DIR__, 2).'/resources/*', GLOB_ONLYDIR) ?: []);
    $needed = [...array_diff($resources, ['resources/css', 'resources/js']), 'app', 'bootstrap', 'config', 'lang', 'public', 'routes'];
    expect(array_diff($needed, $included))->toBe([]);

    // Whatever the package brings, an update through the settings must put in place.
    foreach ($included as $entry) {
        $covered = in_array($entry, ReleaseSwap::FILES, true)
            || array_any(ReleaseSwap::DIRECTORIES, fn (string $dir): bool => $entry === $dir || str_starts_with($entry, $dir.'/'));
        expect($covered || $entry === 'storage')->toBeTrue("$entry is packed but never swapped in");
    }
});

it('moves the staged release in and parks the replaced files', function (): void {
    $this->swap->swap($this->staged, $this->parked, $this->current, $this->operation);

    expect($this->base.'/app/New.php')->toBeFile()
        ->and($this->base.'/app/Old.php')->not->toBeFile()
        ->and(file_get_contents($this->base.'/artisan'))->toBe('new artisan')
        ->and(file_get_contents($this->base.'/.env'))->toBe('secret')
        ->and($this->parked.'/app/Old.php')->toBeFile()
        ->and(file_get_contents($this->parked.'/config/app.php'))->toBe('old config')
        ->and(json_decode((string) file_get_contents($this->parked.'.json'), true))->toBe($this->current)
        ->and($this->staged)->not->toBeDirectory()
        ->and(json_decode((string) file_get_contents($this->result), true))->toMatchArray(['ok' => true, 'operation' => 'apply', 'label' => 'v2'])
        // Also under the name releases before the English rename read.
        ->and(file_get_contents($this->root.'/ergebnis.json'))->toBe(file_get_contents($this->result));
});

it('puts everything back when one entry cannot be moved', function (): void {
    // Something that cannot be moved: on Linux and macOS a read-only directory (to another parent),
    // on Windows – which ignores that – a directory with a file held open.
    chmod($this->base.'/config', 0555);
    $held = PHP_OS_FAMILY === 'Windows' ? fopen($this->base.'/config/app.php', 'r') : false;
    try {
        $this->swap->swap($this->staged, $this->parked, $this->current, $this->operation);
    } finally {
        if ($held !== false) {
            fclose($held);
        }
    }

    expect($this->base.'/app/Old.php')->toBeFile()
        ->and($this->base.'/app/New.php')->not->toBeFile()
        ->and($this->staged.'/app/New.php')->toBeFile()
        ->and(file_get_contents($this->base.'/artisan'))->toBe('old artisan')
        ->and(json_decode((string) file_get_contents($this->result), true))
        ->toMatchArray(['ok' => false, 'error' => 'Lässt sich nicht beiseitelegen: config', 'operation' => 'apply']);
})->skip(
    fn (): bool => function_exists('posix_geteuid') && posix_geteuid() === 0,
    'root ignores directory permissions, so nothing fails to move',
);

it('removes trees, single files and missing paths alike', function (): void {
    writeTree($this->root.'/doomed', ['a/b/c.txt' => 'x', 'd.txt' => 'y']);

    ReleaseSwap::removeTree($this->root.'/doomed');
    ReleaseSwap::removeTree($this->base.'/artisan');
    ReleaseSwap::removeTree($this->root.'/never-existed');

    expect($this->root.'/doomed')->not->toBeDirectory()
        ->and($this->base.'/artisan')->not->toBeFile();
});
