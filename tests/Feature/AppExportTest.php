<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\FolderAudience;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Export\EnmlWriter;
use App\Services\Export\NoteExporter;
use App\Services\Import\Importer;
use App\Services\Notes\Folders;
use App\Services\Notes\FolderTree;
use App\Services\Notes\Notes;
use App\Support\Ids;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
 * The collection for other apps: a Markdown folder as Obsidian keeps a vault,
 * and ENEX files as Evernote writes them. Each is read back here by this
 * app's own importer – what comes back is what another app would see.
 */

/** @return array<string, array{content: string, mtime: int}> path => entry */
function exportedZip(string $format): array
{
    $path = tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, test()->get(route('export.app', $format))->assertOk()->streamedContent());
    // ZIP keeps local time without a zone; the app writes it in its own zone, while
    // libzip reads it in the zone of the process – so both have to agree here.
    $systemZone = getenv('TZ');
    putenv('TZ='.config('app.timezone'));
    $zip = new ZipArchive;
    $zip->open($path);
    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = (array) $zip->statIndex($i);
        $entries[(string) $stat['name']] = ['content' => (string) $zip->getFromIndex($i), 'mtime' => (int) $stat['mtime']];
    }
    $zip->close();
    putenv($systemZone === false ? 'TZ' : 'TZ='.$systemZone);
    unlink($path);

    return $entries;
}

/** The export read back by the importer, as if uploaded on another instance. */
function importExport(array $entries, string $name = 'export.zip'): void
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($entries as $entry => ['content' => $content]) {
        $zip->addFromString($entry, $content);
    }
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    $package = StoredFile::forceCreate([
        'id' => Ids::make(FileKind::Import->idPrefix()), 'kind' => FileKind::Import, 'name' => $name, 'mime' => 'application/zip',
        'size' => strlen($bytes), 'received' => strlen($bytes), 'complete' => true, 'owner_id' => auth()->id(),
    ]);
    StoredFile::disk()->put($package->path(), $bytes);
    $importer = app(Importer::class);
    $job = $importer->prepare($package, auth()->user());
    while (! $job->finished()) {
        $job = $importer->step($job->id, auth()->user(), 0);
    }
}

/** A note below the import folder of $source. */
function imported(string $source, string $title): Note
{
    $root = Folder::where('name', 'Import aus '.$source)->firstOrFail();
    $below = FolderTree::load()->withDescendants([$root->id]);

    return Note::where('title', $title)->whereIn('folder_id', $below)->firstOrFail();
}

beforeEach(function (): void {
    config(['notes.import.directory' => sys_get_temp_dir().'/snowfox-import-'.bin2hex(random_bytes(4))]);
    $this->signIn();

    $upload = fn (string $name, string $bytes, string $kind): string => $this->post(route('files.store'), [
        'file' => UploadedFile::fake()->createWithContent($name, $bytes), 'kind' => $kind,
    ])->assertCreated()->json('id');
    $this->png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->image = $upload('skizze.png', $this->png, 'image');
    $this->contract = $upload('Vertrag final.txt', 'Unterschrieben.', 'attachment');

    $projects = app(Folders::class)->create(null, 'Projekte');
    $this->house = app(Folders::class)->create($projects->id, 'Haus: neu');
    $this->ideas = app(Notes::class)->create(null, 'Ideen', 'Erst denken.');
    // Younger – it gets the number.
    $this->travel(1)->minutes();
    app(Notes::class)->create(null, 'Ideen', 'Gleicher Name.');
    $this->plan = app(Notes::class)->create($this->house->id, 'Plan', implode("\n\n", [
        'Siehe [['.$this->ideas->id.'|die Ideen]].',
        '![Skizze](bild:'.$this->image.')',
        'Der [Vertrag](datei:'.$this->contract.') liegt bei.',
        "- [x] ==Wichtig== für [@Mira](person:us_mira)\n- [ ] Offen",
        "| Raum | m² |\n| --- | --- |\n| Küche | 12 |",
        "```\n[[kein Link]]\n```",
    ]));
    $this->plan->syncTags(['arbeit', 'haus/bau']);
    $this->plan->forceFill(['created_at' => '2024-01-02 10:30:00', 'updated_at' => '2024-03-04 08:15:00'])->saveQuietly();
    app(Notes::class)->create(null, 'Weg', 'Im Papierkorb')->delete();
});

afterEach(function (): void {
    File::deleteDirectory((string) config('notes.import.directory'));
});

it('writes a Markdown folder – folders as directories, files beside, relative links, labels and dates', function (): void {
    $zip = exportedZip('markdown');

    expect(array_keys($zip))->toEqualCanonicalizing(['Ideen.md', 'Ideen (2).md', 'Projekte/Haus neu/Plan.md', 'Anhänge/skizze.png', 'Anhänge/Vertrag final.txt'])
        ->and($zip['Anhänge/skizze.png']['content'])->toBe($this->png)
        ->and($zip['Ideen.md']['content'])->toContain('Erst denken.');

    $plan = $zip['Projekte/Haus neu/Plan.md'];
    expect($plan['content'])->toStartWith("---\ntags:\n  - arbeit\n  - haus/bau\ncreated: 2024-01-02T10:30:00\nupdated: 2024-03-04T08:15:00\n---\n\n")
        ->toContain('Siehe [die Ideen](../../Ideen.md).')
        ->toContain('![Skizze](../../Anhänge/skizze.png)')
        ->toContain('Der [Vertrag](../../Anhänge/Vertrag%20final.txt) liegt bei.')
        ->toContain('- [x] ==Wichtig== für @Mira')
        ->toContain("```\n[[kein Link]]\n```")
        ->not->toContain('title:')
        // The file carries the note's date – Obsidian sorts by it. (ZIP counts in steps of two seconds.)
        ->and(abs($plan['mtime'] - $this->plan->refresh()->updated_at->getTimestamp()))->toBeLessThanOrEqual(2);
});

it('keeps the title in the header where the file name cannot carry it', function (): void {
    app(Notes::class)->create(null, 'Was tun? A/B', 'x');

    expect(exportedZip('markdown')['Was tun A B.md']['content'])->toStartWith("---\ntitle: \"Was tun? A/B\"\n");
});

it('reads its own Markdown export back as an Obsidian vault – nothing lost on the way', function (): void {
    importExport(exportedZip('markdown'));

    $plan = imported('Obsidian', 'Plan');
    preg_match('/\[\[([\w-]+)\|die Ideen\]\]/', $plan->markdown, $link);
    expect(Note::findOrFail($link[1] ?? '')->markdown)->toContain('Erst denken.')
        ->and($plan->folder->name)->toBe('Haus neu')
        ->and($plan->folder->parent->name)->toBe('Projekte')
        ->and($plan->tags())->toBe(['arbeit', 'haus/bau'])
        ->and($plan->created_at->format('Y-m-d H:i'))->toBe('2024-01-02 10:30')
        ->and($plan->markdown)->toMatch('/!\[Skizze\]\(bild:[\w-]+\)/')
        ->toMatch('/\[Vertrag\]\(datei:[\w-]+\)/')
        ->toContain('| Küche | 12 |');
});

it('writes ENEX files – one per folder, files inside, checklists, highlights and dates', function (): void {
    $zip = exportedZip('evernote');
    expect(array_keys($zip))->toEqualCanonicalizing(['Ohne Ordner.enex', 'Projekte - Haus neu.enex']);

    $enex = new DOMDocument;
    expect($enex->loadXML($zip['Projekte - Haus neu.enex']['content'], LIBXML_NONET))->toBeTrue();
    $note = $enex->getElementsByTagName('note')->item(0);
    $content = new DOMDocument;
    $enml = $note->getElementsByTagName('content')->item(0)->textContent;
    expect($content->loadXML($enml, LIBXML_NONET))->toBeTrue()
        ->and($note->getElementsByTagName('title')->item(0)->textContent)->toBe('Plan')
        ->and($note->getElementsByTagName('created')->item(0)->textContent)->toBe('20240102T093000Z')
        ->and(array_map(fn (DOMElement $tag): string => $tag->textContent, iterator_to_array($note->getElementsByTagName('tag'))))->toBe(['arbeit', 'haus/bau'])
        ->and($note->getElementsByTagName('resource'))->toHaveCount(2)
        ->and($enml)->toContain('<en-media hash="'.md5($this->png).'" type="image/png"/>')
        ->toContain('<en-todo checked="true"/>')
        ->toContain('<en-todo checked="false"/>')
        ->toContain('--en-highlight')
        ->toContain('<td>Küche</td>')
        ->toContain('die Ideen')
        ->not->toContain('bild:')
        ->not->toContain('person:');
});

it('reads its own ENEX export back as Evernote notebooks', function (): void {
    importExport(exportedZip('evernote'));

    $plan = imported('Evernote', 'Plan');
    expect($plan->folder->name)->toBe('Projekte - Haus neu')
        ->and($plan->tags())->toBe(['arbeit', 'haus/bau'])
        ->and($plan->created_at->format('Y-m-d H:i'))->toBe('2024-01-02 10:30')
        ->and($plan->markdown)->toContain('- [x] ==Wichtig== für @Mira')
        ->toContain('- [ ] Offen')
        ->toMatch('/!\[[^\]]*\]\(bild:[\w-]+\)/')
        ->toMatch('/\[[^\]]*\]\(datei:[\w-]+\)/')
        ->and(imported('Evernote', 'Ideen')->folder->name)->toBe('Ohne Ordner');
});

it('lets through only what ENML allows', function (): void {
    $writer = new EnmlWriter(fn (string $id): ?array => null);
    $enml = $writer->enml("<script>alert(1)</script>\n\n<p onclick=\"x()\" class=\"y\">Hallo <u>du</u></p>\n\n[weg](javascript:alert(1)) [gut](https://example.org)\n\n![fehlt](bild:bi_weg)");

    // GFM turns the script into text already – it shows, it does not run.
    expect($enml)->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('class=')
        ->not->toContain('javascript')
        ->toContain('<p>Hallo <u>du</u></p>')
        ->toContain('<a href="https://example.org">gut</a>')
        ->toContain('fehlt')
        ->and((new DOMDocument)->loadXML($enml, LIBXML_NONET))->toBeTrue();

    // Evernote cannot fold: a block to reveal arrives open, under its title.
    expect($writer->enml("> [!spoiler]- Frage?\n> Antwort"))->toContain('<strong>Frage?</strong>')->toContain('Antwort')->not->toContain('[!spoiler]');
});

it('exports only what the person sees – and nothing for readers', function (): void {
    $other = User::factory()->writer()->create(['name' => 'Ute']);
    $this->actingAs($other);
    $private = app(Folders::class)->create(null, 'Tagebuch');
    app(Notes::class)->create($private->id, 'Geheim', 'Nur für Ute');
    $private->forceFill(['owner_id' => $other->id])->saveQuietly();
    app(FolderSharing::class)->update($other, $private, FolderAudience::Restricted, []);
    expect(array_keys(exportedZip('markdown')))->toContain('Tagebuch/Geheim.md');

    $this->actingAs(User::factory()->writer()->create());
    expect(array_keys(exportedZip('markdown')))->not->toContain('Tagebuch/Geheim.md')
        ->and(array_keys(exportedZip('evernote')))->not->toContain('Tagebuch.enex');

    $this->actingAs(User::factory()->reader()->create());
    $this->get(route('export.app', 'markdown'))->assertForbidden();
    $this->actingAs($other);
    $this->get('/export/word')->assertNotFound();
});

it('offers both in the settings', function (): void {
    $this->get(route('settings', ['bereich' => 'backup']))
        ->assertSee('Für andere Apps')
        ->assertSee(route('export.app', 'markdown'))
        ->assertSee(route('export.app', 'evernote'));
});

it('names files so every system takes them', function (string $name, string $file): void {
    expect(NoteExporter::segment($name, 'Notiz'))->toBe($file);
})->with([
    ['Was tun?', 'Was tun'],
    ['Ende.', 'Ende'],
    ['  ', 'Notiz'],
    ['CON', 'CON_'],
    ['nul.txt', 'nul_.txt'],
    ['A/B:C', 'A B C'],
]);

it('keeps text by the AI-Assistant marked on the way out and back in', function (): void {
    app(Notes::class)->markAiText($this->plan);

    $markdown = exportedZip('markdown');
    expect($markdown['Projekte/Haus neu/Plan.md']['content'])->toContain("ai_generated: true\n")
        ->and($markdown['Ideen.md']['content'])->not->toContain('ai_generated')
        ->and(exportedZip('evernote')['Projekte - Haus neu.enex']['content'])->toContain('<application-data key="ai-generated">true</application-data>');

    importExport($markdown);
    expect(imported('Obsidian', 'Plan')->ai_text_at)->not->toBeNull()
        ->and(imported('Obsidian', 'Ideen')->ai_text_at)->toBeNull();
});
