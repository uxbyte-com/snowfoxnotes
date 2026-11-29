<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Exceptions\ImportRejected;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Notes\Notes;
use App\Services\Notes\TemplatePackages;
use App\Services\Notes\Templates;
use App\Settings\InstanceSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * Template packages: a ZIP with vorlagen.json and the files – passed on,
 * sold, read in again as a newer version. And the templates that ship with
 * the app, a package of their own.
 */

beforeEach(function (): void {
    $this->signIn();
    $this->travelTo(now()->setDate(2026, 8, 24)->setTime(9, 0));
});

/** @param  array<string, string>  $files */
function packageZip(array $files): string
{
    $path = tempnam(sys_get_temp_dir(), 'pkg');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();

    return $path;
}

it('passes templates on as a package and reads them in elsewhere – files, structure, links', function (): void {
    $image = $this->post(route('files.store'), ['file' => UploadedFile::fake()->image('kopf.png', 2, 2), 'kind' => 'image'])->json('id');
    $elsewhere = app(Notes::class)->create(null, 'Irgendwo');
    Template::create(['name' => 'Tagebuch', 'category' => 'Journaling', 'folder' => 'Journal/{{jahr}}', 'title' => '{{datum}}', 'markdown' => "![Kopf](bild:{$image})\n\nSiehe [[{$elsewhere->id}|Irgendwo]]", 'tags' => ['journal']]);
    Template::create(['name' => 'Projekt', 'folder' => 'Projekt', 'structure' => [
        'folders' => [['path' => [], 'icon' => '']],
        'notes' => [
            ['key' => 'nt_a', 'path' => [], 'title' => 'Start', 'markdown' => 'Weiter zu [[nt_b|Plan]]', 'tags' => []],
            ['key' => 'nt_b', 'path' => [], 'title' => 'Plan', 'markdown' => 'Plan', 'tags' => []],
        ],
    ]]);

    $path = app(TemplatePackages::class)->export(Template::orderBy('name')->get(), 'Meine Vorlagen', 'Zum Ausprobieren', 'Dennis');
    $zip = new ZipArchive;
    $zip->open($path);
    $manifest = json_decode((string) $zip->getFromName('vorlagen.json'), true);
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[] = $zip->getNameIndex($i);
    }
    $zip->close();
    expect($manifest)->format->toBe('snowfox-vorlagen')->id->toBe('meine-vorlagen')->author->toBe('Dennis')
        ->and(array_column($manifest['templates'], 'key'))->toBe(['projekt', 'tagebuch'])
        ->and($files)->toContain('dateien/'.$image.'__kopf.png');

    // Another instance: nothing of it there.
    Template::query()->delete();
    StoredFile::query()->delete();
    $result = app(TemplatePackages::class)->install($path);
    expect($result->sentence())->toBe('„Meine Vorlagen“: 2 Vorlagen hinzugefügt.');

    $diary = Template::where('name', 'Tagebuch')->sole();
    $newImage = StoredFile::sole();
    expect($diary)->package->toBe('meine-vorlagen')->package_key->toBe('tagebuch')->folder->toBe('Journal/{{jahr}}')->category->toBe('Journaling')
        ->and($diary->markdown)->toBe("![Kopf](bild:{$newImage->id})\n\nSiehe Irgendwo")
        ->and($newImage->name)->toBe('kopf.png');
    $start = app(Templates::class)->use(Template::where('name', 'Projekt')->sole(), null);
    expect($start->markdown)->toBe('Weiter zu [['.Note::where('title', 'Plan')->value('id').'|Plan]]');

    // A newer version replaces, it does not double.
    $diary->update(['description' => 'geändert']);
    expect(app(TemplatePackages::class)->install($path)->sentence())->toBe('„Meine Vorlagen“: 0 Vorlagen hinzugefügt, 2 Vorlagen aktualisiert.')
        ->and(Template::count())->toBe(2)
        ->and($diary->refresh()->description)->toBe('');
    unlink($path);
});

it('finds the manifest in the one folder a shop wrapped the package in', function (): void {
    $path = packageZip(['Journaling-Paket/vorlagen.json' => json_encode(['format' => 'snowfox-vorlagen', 'version' => 1, 'id' => 'shop.journaling', 'name' => 'Journaling', 'templates' => [['key' => 'morgen', 'name' => 'Morgenseiten', 'markdown' => '3 Seiten']]])]);

    expect(app(TemplatePackages::class)->install($path)->sentence())->toBe('„Journaling“: 1 Vorlage hinzugefügt.')
        ->and(Template::sole()->markdown)->toBe('3 Seiten');
    unlink($path);
});

it('turns down what is no package, or one for a newer Snowfox', function (array $files, string $message): void {
    $path = packageZip($files);
    expect(fn () => app(TemplatePackages::class)->install($path))->toThrow(ImportRejected::class, $message)
        ->and(Template::count())->toBe(0);
    unlink($path);
})->with([
    'no manifest' => [['notizen.json' => '{}'], 'Das ist kein Vorlagen-Paket'],
    'other format' => [['vorlagen.json' => '{"format":"etwas","id":"x"}'], 'Das ist kein Vorlagen-Paket'],
    'bad id' => [['vorlagen.json' => '{"format":"snowfox-vorlagen","id":"../x"}'], 'Das ist kein Vorlagen-Paket'],
    'newer' => [['vorlagen.json' => '{"format":"snowfox-vorlagen","version":9,"id":"x"}'], 'neuere Fassung'],
]);

it('offers the templates that ship with the app – one or all, in the instance language', function (): void {
    $panel = Livewire::test(TemplateGallery::class)->call('showTab', 'available')->assertSee('Tagebuch')->assertSee('Alle hinzufügen');

    $panel->call('addBuiltIn', 'sprint')->assertSee('„Grundausstattung“: 1 Vorlage hinzugefügt.');
    $sprint = Template::sole();
    expect($sprint->isStructure())->toBeTrue()->and($sprint->package)->toBe(TemplatePackages::BUILT_IN);

    $first = app(Templates::class)->use($sprint, null);
    $root = Folder::where('name', 'Sprint KW 35')->sole();
    expect(Note::where('folder_id', $root->id)->count())->toBe(4)
        ->and($first->title)->toBe('Sprint-Planung KW 35')
        ->and($first->markdown)->toContain('[['.Note::where('title', 'Daily-Notizen')->value('id').'|Daily-Notizen]]');

    $panel->call('addBuiltIn')->assertDontSee('Alle hinzufügen');
    $count = count(json_decode((string) file_get_contents(resource_path('templates/de.json')), true)['templates']);
    expect(Template::count())->toBe($count);

    app(InstanceSettings::class)->setLanguage(Language::English);
    Template::query()->delete();
    $this->actingAs($this->user->fresh());
    app()->setLocale('en');
    app(TemplatePackages::class)->installBuiltIn(['tagebuch']);
    expect(Template::sole()->name)->toBe('Journal');
});

it('leaves a changed built-in template alone when all are added – and offers the newer one to take over', function (): void {
    app(TemplatePackages::class)->installBuiltIn(['tagebuch']);
    $mine = Template::sole();
    $mine->update(['markdown' => 'Mein eigenes Tagebuch']);

    $panel = Livewire::test(TemplateGallery::class)->call('showTab', 'available')->assertSee('Neue Fassung');
    $panel->call('addBuiltIn');
    expect($mine->fresh()?->markdown)->toBe('Mein eigenes Tagebuch')
        ->and(Template::count())->toBe(count(app(TemplatePackages::class)->builtIn()));

    $panel->call('show', 'builtin', 'tagebuch')->assertSee('Neue Fassung übernehmen');
    Livewire::test(TemplateGallery::class)->call('show', 'template', $mine->id)->assertSee('Neue Fassung ansehen');

    $panel->call('addBuiltIn', 'tagebuch');
    expect($mine->fresh()?->markdown)->toContain('[!spoiler]-')
        ->and(collect(app(TemplatePackages::class)->builtIn())->where('newer', true))->toBeEmpty();
    $panel->call('show', 'builtin', 'tagebuch')->assertDontSee('Neue Fassung übernehmen');
});

it('keeps both languages of the built-in templates in step', function (): void {
    $de = json_decode((string) file_get_contents(resource_path('templates/de.json')), true);
    $en = json_decode((string) file_get_contents(resource_path('templates/en.json')), true);

    expect(array_column($en['templates'], 'key'))->toBe(array_column($de['templates'], 'key'))
        ->and($en['id'])->toBe($de['id']);
});

it('reads a package and builds one in the gallery', function (): void {
    $path = packageZip(['vorlagen.json' => json_encode(['format' => 'snowfox-vorlagen', 'version' => 1, 'id' => 'x.y', 'name' => 'Paket', 'templates' => [['key' => 'a', 'name' => 'A']]])]);

    Livewire::test(TemplateGallery::class)
        ->set('package', UploadedFile::fake()->createWithContent('paket.zip', (string) file_get_contents($path)))
        ->assertSee('„Paket“: 1 Vorlage hinzugefügt.')
        ->call('startExport')
        ->assertSet('exportIds', [Template::sole()->id])
        ->set('exportName', 'Mein Paket')
        ->call('downloadPackage')
        ->assertFileDownloaded('mein-paket.zip');
    unlink($path);
});

it('asks the online catalog only when someone opens it – free packages right in, others to the shop', function (): void {
    config(['notes.template_catalog' => 'https://vorlagen.example.org/katalog.json']);
    $package = packageZip(['vorlagen.json' => json_encode(['format' => 'snowfox-vorlagen', 'version' => 1, 'id' => 'shop.morgen', 'name' => 'Morgenroutine', 'templates' => [['key' => 'a', 'name' => 'Morgenseiten']]])]);
    Http::fake([
        'vorlagen.example.org/katalog.json' => Http::response(['packages' => [
            ['id' => 'shop.morgen', 'name' => 'Morgenroutine', 'author' => 'Dennis', 'templates' => 1, 'language' => 'de', 'download' => 'https://vorlagen.example.org/morgen.zip'],
            ['id' => 'shop.business', 'name' => 'Business-Paket', 'templates' => 30, 'price' => '19 €', 'url' => 'https://shop.example.org/business', 'download' => 'https://vorlagen.example.org/business.zip'],
            ['id' => 'shop.english', 'name' => 'English only', 'language' => 'en', 'download' => 'https://vorlagen.example.org/en.zip'],
            ['id' => 'shop.unsafe', 'name' => 'Unsicher', 'download' => 'http://vorlagen.example.org/x.zip'],
        ]]),
        'vorlagen.example.org/morgen.zip' => Http::response((string) file_get_contents($package)),
    ]);

    $panel = Livewire::test(TemplateGallery::class)->call('showTab', 'market')->assertSee('Erst jetzt fragt Snowfox bei vorlagen.example.org nach');
    Http::assertNothingSent();

    $panel->call('openCatalog')
        ->assertSee('Morgenroutine')
        ->assertSee('Kostenlos')
        ->assertSee('19 €')
        ->assertDontSee('English only')
        ->call('show', 'offer', 'shop.morgen')
        ->assertSee('Von Dennis')
        ->call('show', 'offer', 'shop.business')
        ->assertSeeHtml('href="https://shop.example.org/business"')
        ->assertSee('Im Shop kaufen – 19 €')
        ->call('addFromCatalog', 'shop.morgen')
        ->assertSee('„Morgenroutine“: 1 Vorlage hinzugefügt.')
        ->call('addFromCatalog', 'shop.business')
        ->assertSee('Dieses Paket gibt es nur im Shop.')
        ->call('addFromCatalog', 'shop.unsafe')
        ->assertSee('Dieses Paket gibt es nur im Shop.');
    expect(Template::sole()->package)->toBe('shop.morgen');
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'business.zip'));
    unlink($package);
});

it('says so when the catalog cannot be reached, and shows none without an address', function (): void {
    Livewire::test(TemplateGallery::class)->assertDontSee('Marktplatz');

    config(['notes.template_catalog' => 'https://vorlagen.example.org/katalog.json']);
    Http::fake(['*' => Http::response('kaputt', 500)]);
    Livewire::test(TemplateGallery::class)->call('openCatalog')->assertSee('Der Katalog ist gerade nicht erreichbar.');
});

it('refuses a catalog package that is not what the catalog says', function (): void {
    config(['notes.template_catalog' => 'https://vorlagen.example.org/katalog.json']);
    $other = packageZip(['vorlagen.json' => json_encode(['format' => 'snowfox-vorlagen', 'version' => 1, 'id' => 'jemand.anders', 'templates' => [['key' => 'a', 'name' => 'A']]])]);
    Http::fake([
        'vorlagen.example.org/katalog.json' => Http::response(['packages' => [['id' => 'shop.morgen', 'download' => 'https://vorlagen.example.org/morgen.zip']]]),
        'vorlagen.example.org/morgen.zip' => Http::response((string) file_get_contents($other)),
    ]);

    Livewire::test(TemplateGallery::class)->call('openCatalog')->call('addFromCatalog', 'shop.morgen')
        ->assertSee('Das Paket passt nicht zu seinem Eintrag im Katalog.');
    unlink($other);
});
