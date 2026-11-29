<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\UpdateOperation;
use App\Models\StoredFile;
use App\Services\Update\ReleaseSwap;
use App\Services\Update\Updater;
use Tests\TestCase;

/*
 * Checking an update package. The swap of the directories itself is covered
 * by tests/Unit/ReleaseSwapTest.php on a temporary directory – here it would
 * hit the project itself.
 */

/**
 * Builds a package the way `php artisan release:manifest` does.
 *
 * @param  array<string, string>  $files  content by path
 * @param  array<string, string>|null  $manifestFiles  checksums by path – computed from `$files` by default
 * @param  array<string, string>  $extra  files outside the manifest, such as the signature of older releases
 */
function updatePackage(TestCase $test, array $files, ?array $manifestFiles = null, string $version = 'test-2', array $extra = []): string
{
    $manifest = (string) json_encode([
        'app' => 'notizen',
        'version' => $version,
        'built' => gmdate('c'),
        'files' => $manifestFiles ?? array_map(fn (string $content): string => hash('sha256', $content), $files),
    ]);

    $zip = new ZipArchive;
    $zip->open($test->zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->addFromString('UPDATE-MANIFEST.json', $manifest);
    foreach ($extra as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $test->zip;
}

/** Adds or replaces one file in an existing package without touching its manifest. */
function tamperWith(string $package, string $name, string $content): string
{
    $zip = new ZipArchive;
    $zip->open($package);
    $zip->addFromString($name, $content);
    $zip->close();

    return $package;
}

beforeEach(function (): void {
    // Its own storage: `discard()` afterwards must not touch an update prepared in the real one.
    $this->storage = sys_get_temp_dir().'/updater-test-'.bin2hex(random_bytes(4));
    mkdir($this->storage.'/app', 0775, true);
    $this->app->useStoragePath($this->storage);
    $this->zip = tempnam(sys_get_temp_dir(), 'update').'.zip';
});

afterEach(function (): void {
    app(Updater::class)->discard();
    @unlink($this->zip);
    ReleaseSwap::removeTree($this->storage);
});

it('unpacks a package but leaves .env, database and storage out', function (): void {
    $info = app(Updater::class)->prepare(updatePackage($this, [
        'app/Neu.php' => '<?php // new',
        '.env' => 'APP_KEY=fremd',
        'database/database.sqlite' => 'fremd',
        'storage/app/irgendwas' => 'fremd',
    ]));

    expect($info->version)->toBe('test-2')
        ->and(app(Updater::class)->prepared()?->version)->toBe('test-2');
    $staged = storage_path('app/update/staged');
    expect($staged.'/app/Neu.php')->toBeFile()
        ->and($staged.'/.env')->not->toBeFile()
        ->and($staged.'/database/database.sqlite')->not->toBeFile()
        ->and($staged.'/storage/app/irgendwas')->not->toBeFile();
});

it('takes a package without any signature, and still one of the older signed releases', function (): void {
    expect(app(Updater::class)->prepare(updatePackage($this, ['app/Neu.php' => '<?php']))->version)->toBe('test-2');

    $signed = updatePackage($this, ['app/Neu.php' => '<?php'], extra: ['UPDATE-SIGNATUR' => 'aus einem älteren Release']);
    expect(app(Updater::class)->prepare($signed)->files)->toBe(1)
        ->and(storage_path('app/update/staged/UPDATE-SIGNATUR'))->not->toBeFile();
});

it('rejects a ZIP that is no update package', function (): void {
    $zip = new ZipArchive;
    $zip->open($this->zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('app/Neu.php', '<?php');
    $zip->close();

    app(Updater::class)->prepare($this->zip);
})->throws(RuntimeException::class, 'Im Paket fehlt UPDATE-MANIFEST.json');

it('rejects a package whose content does not match the manifest', function (string $name, string $content, string $problem): void {
    $package = tamperWith(updatePackage($this, ['app/Neu.php' => '<?php // genuine']), $name, $content);

    expect(fn () => app(Updater::class)->prepare($package))->toThrow(RuntimeException::class, $problem)
        ->and(app(Updater::class)->prepared())->toBeNull();
})->with([
    'changed file' => ['app/Neu.php', '<?php // injected', 'Prüfsumme stimmt nicht'],
    'extra file' => ['app/Extra.php', '<?php // not in the manifest', 'ohne Eintrag im Manifest'],
]);

it('rejects paths leading out of the app', function (): void {
    app(Updater::class)->prepare(updatePackage($this, ['../../ausbruch.php' => '<?php']));
})->throws(RuntimeException::class, 'Unzulässiger Pfad');

it('refuses a package older than the running build, but takes a newer one', function (): void {
    config(['notes.version' => '2026-10-15.0930-abc1234']);

    // Intact, but older – it may still carry a bug fixed since.
    expect(fn () => app(Updater::class)->prepare(updatePackage($this, ['app/Neu.php' => '<?php'], version: '2026-09-01.1200-def5678')))
        ->toThrow(RuntimeException::class, 'älter als die laufende Fassung')
        ->and(app(Updater::class)->prepared())->toBeNull();

    expect(app(Updater::class)->prepare(updatePackage($this, ['app/Neu.php' => '<?php'], version: '2026-10-20.0800-aaa1111'))->version)
        ->toBe('2026-10-20.0800-aaa1111');
});

it('offers updates in the settings without any key, a development build too', function (): void {
    config(['notes.version' => Updater::DEVELOPMENT_VERSION]);

    expect(app(Updater::class)->problem())->toBeNull();
})->skip(fn (): bool => ! is_writable(base_path('vendor')), 'needs a writable project');

it('never serves update packages', function (): void {
    $this->signIn();
    $bytes = 'PK..';
    $update = StoredFile::factory()->ofKind(FileKind::Update)->create(['name' => 'notizen-release.zip', 'mime' => 'application/zip', 'size' => 4, 'received' => 4]);
    $attachment = StoredFile::factory()->create(['name' => 'notizen-release.zip', 'mime' => 'application/zip', 'size' => 4, 'received' => 4]);
    StoredFile::disk()->put($update->path(), $bytes);
    StoredFile::disk()->put($attachment->path(), $bytes);

    $this->get(route('files.show', $update->id))->assertNotFound();
    // The same bytes as an attachment are served – the kind alone decides.
    $this->get(route('files.show', $attachment->id))->assertOk();
});

it('accepts a package prepared by release:manifest and hard-codes its version', function (): void {
    $stage = $this->storage.'/stage';
    mkdir($stage.'/config', 0775, true);
    mkdir($stage.'/app', 0775, true);
    copy(config_path('notes.php'), $stage.'/config/notes.php');
    file_put_contents($stage.'/app/Neu.php', '<?php // new');

    $this->artisan('release:manifest', ['stage' => $stage, 'version' => 'v9'])->assertSuccessful();

    $zip = new ZipArchive;
    $zip->open($this->zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (['config/notes.php', 'app/Neu.php', 'UPDATE-MANIFEST.json'] as $name) {
        $zip->addFile($stage.'/'.$name, $name);
    }
    $zip->close();

    expect(app(Updater::class)->prepare($this->zip)->version)->toBe('v9')
        ->and((string) file_get_contents(storage_path('app/update/staged/config/notes.php')))->toContain("'version' => 'v9',");
});

it('finds the previous release and the last result under the names of older releases', function (): void {
    $legacy = storage_path('app/update');
    mkdir($legacy.'/vorher', 0775, true);
    file_put_contents($legacy.'/vorher.json', json_encode(['version' => 'alt-1', 'built' => '2026-10-01T00:00:00+00:00', 'files' => 12]));
    file_put_contents($legacy.'/ergebnis.json', json_encode(['ok' => true, 'label' => 'Zurück', 'at' => time()]));
    $updater = app(Updater::class);

    expect($updater->previous()?->version)->toBe('alt-1')
        ->and($updater->hasResult())->toBeTrue()
        ->and($updater->takeResult())->ok->toBeTrue()->operation->toBe(UpdateOperation::Rollback)
        // Read once – then gone.
        ->and($updater->hasResult())->toBeFalse();
});
