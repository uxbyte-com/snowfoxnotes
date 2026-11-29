<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\ImportSource;
use App\Exceptions\ImportRejected;
use App\Livewire\Settings\BackupPanel;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Import\Importer;
use App\Services\Import\ImportJob;
use App\Support\Ids;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/*
 * Notes from Obsidian, Notion and Evernote. The exports are built here the way
 * the apps write them; the import runs in steps as in the browser.
 */

const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

/** An uploaded export, as the chunked upload leaves it. */
function exportPackage(string $bytes, string $name = 'export.zip', ?User $owner = null): StoredFile
{
    $file = StoredFile::forceCreate([
        'id' => Ids::make(FileKind::Import->idPrefix()), 'kind' => FileKind::Import, 'name' => $name, 'mime' => 'application/zip',
        'size' => strlen($bytes), 'received' => strlen($bytes), 'complete' => true, 'owner_id' => ($owner ?? auth()->user())?->id,
    ]);
    StoredFile::disk()->put($file->path(), $bytes);

    return $file;
}

/** @param  array<string, string>  $files  path => content */
function zipOf(array $files): string
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

/** Prepares and runs an import to its end, a note per step. */
function importAll(StoredFile $package): ImportJob
{
    $importer = app(Importer::class);
    $job = $importer->prepare($package, auth()->user());
    while (! $job->finished()) {
        $job = $importer->step($job->id, auth()->user(), 0);
    }

    return $job;
}

function noteTitled(string $title): Note
{
    return Note::where('title', $title)->firstOrFail();
}

beforeEach(function (): void {
    config(['notes.import.directory' => sys_get_temp_dir().'/snowfox-import-'.bin2hex(random_bytes(4))]);
    $this->signIn();
});

afterEach(function (): void {
    File::deleteDirectory((string) config('notes.import.directory'));
});

it('brings an Obsidian vault over – folders, links, embeds, tags and dates', function (): void {
    $package = exportPackage(zipOf([
        'Mein Vault/.obsidian/workspace.json' => '{}',
        'Mein Vault/Ideen.md' => "# Ideen\n\nErst denken.",
        'Mein Vault/Projekte/Plan.md' => implode("\n", [
            '---', 'tags: [arbeit, "#wichtig"]', 'created: 2024-01-02', '---',
            '# Plan', '',
            'Siehe [[Ideen]] und [[Ideen#Ziel|die Ziele]].',
            '![[skizze.png]]',
            '![[Fehlt.png]]',
            'Der [Vertrag](../Anhänge/Vertrag%20final.pdf) liegt bei. ^abc1',
            '> [!tip] Merke dir das',
            '> Inhalt',
            '',
            '> [!faq]- Wer hat es erfunden?',
            '> Niemand.',
            '',
            '%%nur für mich%%',
            'Mit #inline/tag und `[[kein Link]] #kein`.',
            '```', '[[auch kein Link]]', '```',
        ]),
        'Mein Vault/attachments/skizze.png' => base64_decode(PIXEL),
        'Mein Vault/Anhänge/Vertrag final.pdf' => '%PDF-1.4 …',
    ]));

    $importer = app(Importer::class);
    $preview = $importer->prepare($package, auth()->user());
    expect($preview->source)->toBe(ImportSource::Obsidian)
        ->and($preview->total())->toBe(2)
        ->and($preview->folderCount)->toBe(1)
        ->and($preview->attachmentCount)->toBe(2);
    while (! $preview->finished()) {
        $preview = $importer->step($preview->id, auth()->user(), 0);
    }

    $root = Folder::where('name', 'Import aus Obsidian')->firstOrFail();
    $plan = noteTitled('Plan');
    $ideen = noteTitled('Ideen');
    $image = StoredFile::where('name', 'skizze.png')->firstOrFail();
    expect($root->parent_id)->toBeNull()
        ->and($plan->folder->name)->toBe('Projekte')
        ->and($plan->folder->parent_id)->toBe($root->id)
        ->and($ideen->folder_id)->toBe($root->id)
        ->and($plan->tags())->toEqualCanonicalizing(['arbeit', 'wichtig', 'inline/tag'])
        ->and($plan->created_at->toDateString())->toBe('2024-01-02')
        ->and($image->kind)->toBe(FileKind::Image)
        ->and($image->width)->toBe(1)
        ->and(StoredFile::where('name', 'Vertrag final.pdf')->value('kind'))->toBe(FileKind::Attachment)
        ->and(Note::where('title', 'workspace')->exists())->toBeFalse();
    expect($plan->markdown)
        ->toContain('[['.$ideen->id.'|Ideen]]')
        ->toContain('[['.$ideen->id.'|die Ziele]]')
        ->toContain('](bild:'.$image->id.')')
        ->toContain('Fehlt.png')
        ->toContain('[Vertrag](datei:')
        ->toContain('> **Merke dir das**')
        ->toContain("> [!spoiler]- Wer hat es erfunden?\n> Niemand.")
        ->toContain('`[[kein Link]] #kein`')
        ->toContain("```\n[[auch kein Link]]\n```")
        ->not->toContain('nur für mich')
        ->not->toContain('^abc1')
        ->not->toStartWith('# Plan');
});

it('keeps an import to the person who made it until they share it', function (): void {
    importAll(exportPackage(zipOf(['Notiz.md' => 'Privat'])));
    $root = Folder::where('name', 'Import aus Obsidian')->firstOrFail();

    expect($root->isRestricted())->toBeTrue();
    $this->actingAs(User::factory()->admin()->create());
    expect(Folder::find($root->id))->toBeNull()
        ->and(Note::where('title', 'Notiz')->exists())->toBeFalse();
});

it('reads a Notion export – without its ids, pages with subpages as folders, databases as tables', function (): void {
    $p = 'Projekte 0123456789abcdef0123456789abcdef';
    $package = exportPackage(zipOf([
        "Export-1a2b/$p.md" => "# Projekte\n\nSiehe [Roadmap](Projekte%200123456789abcdef0123456789abcdef/Roadmap%20fedcba9876543210fedcba9876543210.md) und die [Aufgaben](Projekte%200123456789abcdef0123456789abcdef/Aufgaben%2011112222333344445555666677778888.csv).\n\n![Bild](Projekte%200123456789abcdef0123456789abcdef/bild.png)",
        "Export-1a2b/$p/Roadmap fedcba9876543210fedcba9876543210.md" => "# Roadmap\n\nStatus: Offen\n\n<aside>\n💡 Wichtig\n</aside>\n\n<details>\n<summary>Warum <b>so</b>?</summary>\n\n    Weil.\n\n    <details><summary>Und dann?</summary>Weiter.</details>\n</details>",
        "Export-1a2b/$p/Aufgaben 11112222333344445555666677778888.csv" => "Name,Status\nNur sichtbar,x\n",
        "Export-1a2b/$p/Aufgaben 11112222333344445555666677778888_all.csv" => "Name,Status\nTask 1,Offen\n\"Mit, Komma\",Fertig\n",
        "Export-1a2b/$p/Aufgaben 11112222333344445555666677778888/Task 1 99998888777766665555444433332222.md" => "# Task 1\n\nStatus: Offen",
        "Export-1a2b/$p/bild.png" => base64_decode(PIXEL),
    ]));

    $job = importAll($package);

    $projekte = noteTitled('Projekte');
    $roadmap = noteTitled('Roadmap');
    $aufgaben = noteTitled('Aufgaben');
    expect($job->source)->toBe(ImportSource::Notion)
        ->and($projekte->folder->name)->toBe('Projekte')
        ->and($roadmap->folder_id)->toBe($projekte->folder_id)
        ->and(noteTitled('Task 1')->folder->name)->toBe('Aufgaben')
        ->and(noteTitled('Task 1')->folder->parent_id)->toBe($projekte->folder_id)
        ->and(Note::where('title', 'like', '%0123456789abcdef%')->exists())->toBeFalse()
        ->and(Folder::where('name', 'like', '%0123456789abcdef%')->exists())->toBeFalse();
    expect($projekte->markdown)
        ->toContain('[['.$roadmap->id.'|Roadmap]]')
        ->toContain('[['.$aufgaben->id.'|Aufgaben]]')
        ->toContain('](bild:')
        ->not->toStartWith('# Projekte');
    expect($roadmap->markdown)->toContain('> 💡 Wichtig')->toContain('Status: Offen')
        ->toContain("> [!spoiler]- Warum so?\n> Weil.\n>\n> > [!spoiler]- Und dann?\n> > Weiter.")
        ->not->toContain('<details>');
    expect($aufgaben->markdown)->toContain('| Name | Status |')->toContain('| Mit, Komma | Fertig |')->not->toContain('Nur sichtbar');
});

it('reads a large Notion export that comes as a ZIP of ZIPs', function (): void {
    $package = exportPackage(zipOf([
        'Export-Part-1.zip' => zipOf(['A 0123456789abcdef0123456789abcdef.md' => "# A\n\nSiehe [B](B%20fedcba9876543210fedcba9876543210.md)"]),
        'Export-Part-2.zip' => zipOf(['B fedcba9876543210fedcba9876543210.md' => "# B\n\nZweiter Teil"]),
    ]));

    importAll($package);

    expect(noteTitled('A')->markdown)->toContain('[['.noteTitled('B')->id.'|B]]');
});

it('turns Evernote notes into Markdown – lists, checklists, tables, files, tags and dates', function (): void {
    $pixel = base64_decode(PIXEL);
    $enml = '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE en-note SYSTEM "http://xml.evernote.com/pub/enml2.dtd"><en-note>'
        .'<h1>Einkauf</h1><div>Für <b>Samstag</b> und <i>Sonntag</i>&nbsp;– 5 * 3</div>'
        .'<ul><li>Milch</li><li>Brot<ul><li>Vollkorn</li></ul></li></ul>'
        .'<div><en-todo checked="true"/>erledigt</div><div><en-todo/>offen</div>'
        .'<table><tr><td>A</td><td>B</td></tr><tr><td>1</td><td>2 | 3</td></tr></table>'
        .'<div><en-media type="image/png" hash="'.md5($pixel).'"/></div>'
        .'<div style="-en-codeblock:true"><div>echo "hi";</div><div>exit;</div></div>'
        .'<div><a href="https://snowfox.example">Snowfox</a> und <span style="--en-highlight:yellow;background-color: #ffef9e;">markiert</span></div>'
        .'</en-note>';
    $enex = '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE en-export SYSTEM "http://xml.evernote.com/pub/evernote-export4.dtd"><en-export>'
        .'<note><title>Wochenende &amp; mehr</title><created>20240115T093000Z</created><updated>20240116T101500Z</updated><tag>privat</tag><tag>einkauf</tag>'
        .'<content><![CDATA['.$enml.']]></content>'
        .'<resource><data encoding="base64">'.PIXEL.'</data><mime>image/png</mime><resource-attributes><file-name>foto.png</file-name></resource-attributes></resource>'
        .'<resource><data encoding="base64">'.base64_encode('Rechnung').'</data><mime>application/pdf</mime><resource-attributes><file-name>rechnung.pdf</file-name></resource-attributes></resource>'
        .'</note><note><title>Zweite</title><content><![CDATA[<en-note><div>Kurz</div></en-note>]]></content></note></en-export>';

    $job = importAll(exportPackage($enex, 'Privat.enex'));

    $note = noteTitled('Wochenende & mehr');
    expect($job->source)->toBe(ImportSource::Evernote)
        ->and($job->imported)->toBe(2)
        ->and($note->folder->name)->toBe('Import aus Evernote')
        ->and($note->tags())->toEqualCanonicalizing(['privat', 'einkauf'])
        // 09:30 UTC is 10:30 in the app's time zone (Europe/Berlin).
        ->and($note->created_at->toDateTimeString())->toBe('2024-01-15 10:30:00')
        ->and($note->updated_at->toDateTimeString())->toBe('2024-01-16 11:15:00')
        ->and(StoredFile::where('name', 'foto.png')->value('kind'))->toBe(FileKind::Image);
    expect($note->markdown)
        ->toContain('# Einkauf')
        ->toContain('Für **Samstag** und *Sonntag* – 5 \* 3')
        ->toContain("- Milch\n- Brot\n  - Vollkorn")
        ->toContain('- [x] erledigt')
        ->toContain('- [ ] offen')
        ->toContain("| A | B |\n| --- | --- |\n| 1 | 2 \\| 3 |")
        ->toContain('](bild:')
        ->toContain("```\necho \"hi\";\nexit;\n```")
        ->toContain('[Snowfox](https://snowfox.example)')
        ->toContain('==markiert==')
        ->toContain('[rechnung.pdf](datei:');
});

it('gives each notebook of an Evernote ZIP its own folder', function (): void {
    $enex = fn (string $title): string => '<?xml version="1.0"?><en-export><note><title>'.$title.'</title><content><![CDATA[<en-note><div>x</div></en-note>]]></content></note></en-export>';

    importAll(exportPackage(zipOf(['Rezepte.enex' => $enex('Kuchen'), 'Arbeit.enex' => $enex('Protokoll')])));

    expect(noteTitled('Kuchen')->folder->name)->toBe('Rezepte')
        ->and(noteTitled('Protokoll')->folder->name)->toBe('Arbeit');
});

it('reads no file the ENEX points to – a file with entities of its own is refused', function (): void {
    $secret = tempnam(sys_get_temp_dir(), 'secret');
    file_put_contents($secret, 'GEHEIMNIS');
    $uri = 'file:///'.ltrim(str_replace('\\', '/', $secret), '/');
    $enex = '<?xml version="1.0"?><!DOCTYPE en-export [<!ENTITY xxe SYSTEM "'.$uri.'">]><en-export>'
        .'<note><title>Falle &xxe;</title><content><![CDATA[<en-note><div>Text</div></en-note>]]></content></note></en-export>';

    expect(fn () => importAll(exportPackage($enex, 'falle.enex')))->toThrow(ImportRejected::class, 'eigene XML-Entitäten')
        ->and(Note::where('title', 'like', '%GEHEIMNIS%')->exists())->toBeFalse()
        ->and(Note::where('markdown', 'like', '%GEHEIMNIS%')->exists())->toBeFalse();
    unlink($secret);
});

it('imports in steps, keeps going after a cut-off step and numbers a second import', function (): void {
    $files = ['Eins.md' => 'a', 'Zwei.md' => 'b', 'Drei.md' => 'c'];
    $importer = app(Importer::class);
    $job = $importer->prepare(exportPackage(zipOf($files)), auth()->user());

    $job = $importer->step($job->id, auth()->user(), 0);
    expect($job->cursor)->toBe(1)->and(Note::count())->toBe(1);

    $job = $importer->step($job->id, auth()->user(), 0);
    $job = $importer->step($job->id, auth()->user(), 0);
    expect($job->finished())->toBeTrue()
        ->and($job->imported)->toBe(3)
        ->and($importer->find($job->id, auth()->user()))->toBeNull()
        ->and(StoredFile::where('kind', FileKind::Import)->exists())->toBeFalse();

    importAll(exportPackage(zipOf($files)));
    expect(Folder::where('name', 'Import aus Obsidian (2)')->exists())->toBeTrue()
        ->and(Note::where('title', 'Eins')->count())->toBe(2);
});

it('imports only for people who write, only their own uploads, and turns down other files', function (): void {
    $importer = app(Importer::class);
    $theirs = exportPackage(zipOf(['A.md' => 'a']));
    $job = $importer->prepare($theirs, auth()->user());

    $other = $this->signIn(User::factory()->writer()->create());
    expect(fn () => $importer->step($job->id, $other))->toThrow(ImportRejected::class, 'Dieser Import ist nicht mehr da.');

    $reader = $this->signIn(User::factory()->reader()->create());
    expect(fn () => $importer->prepare(exportPackage(zipOf(['A.md' => 'a']), owner: $reader), $reader))->toThrow(ImportRejected::class);

    $this->signIn($other);
    $photo = exportPackage(zipOf(['bild.png' => base64_decode(PIXEL)]));
    expect(fn () => $importer->prepare($photo, $other))->toThrow(ImportRejected::class, 'Das ist kein Export aus Obsidian, Notion oder Evernote.')
        ->and(StoredFile::find($photo->id))->toBeNull();
});

it('lets an import be cancelled – what came in stays, package and working files go', function (): void {
    $importer = app(Importer::class);
    $job = $importer->prepare(exportPackage(zipOf(['Eins.md' => 'a', 'Zwei.md' => 'b'])), auth()->user());
    $job = $importer->step($job->id, auth()->user(), 0);

    $importer->cancel($job->id, auth()->user());

    expect(Note::count())->toBe(1)
        ->and($importer->find($job->id, auth()->user()))->toBeNull()
        ->and(StoredFile::where('kind', FileKind::Import)->exists())->toBeFalse();
});

it('never serves an export package', function (): void {
    $package = exportPackage(zipOf(['A.md' => 'a']));

    $this->get(route('files.show', $package->id))->assertNotFound();
});

it('walks through an import in the settings – preview, steps, summary – and picks it up again after a reload', function (): void {
    $package = exportPackage(zipOf(['Reisen/Rom.md' => 'Kolosseum', 'Reisen/Paris.md' => 'Louvre', 'Bild.png' => base64_decode(PIXEL)]));
    config(['notes.import.step_seconds' => 0]);

    $panel = Livewire::test(BackupPanel::class)
        ->call('prepareImport', $package->id)
        ->assertSee('Gefunden in Obsidian: 2 Notizen in 1 Ordner, dazu 1 Datei im Export.')
        ->assertSee('Jetzt einlesen');
    $panel->call('runImport')->assertSee('1 von 2 Notizen aus Obsidian eingelesen');

    // Reloaded in between: the import waits to go on.
    Livewire::test(BackupPanel::class)->assertSee('Weiter einlesen')
        ->call('runImport')
        ->assertSet('importId', null)
        ->assertSee('2 Notizen aus Obsidian eingelesen. Sie liegen im Ordner „Import aus Obsidian“');
});

it('keeps the import from readers', function (): void {
    $this->signIn(User::factory()->reader()->create());

    Livewire::test(BackupPanel::class)->call('prepareImport', 'im_x')->assertForbidden();
});

it('refuses an Evernote file that declares entities of its own', function (): void {
    $dtd = '<!ENTITY lol0 "lollollollol">';
    for ($i = 1; $i <= 9; $i++) {
        $dtd .= '<!ENTITY lol'.$i.' "'.str_repeat('&lol'.($i - 1).';', 10).'">';
    }
    $enex = '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE en-export ['.$dtd.']><en-export>'
        .'<note><title>&lol9;</title><content>x</content></note></en-export>';

    expect(fn () => importAll(exportPackage($enex, 'Bombe.enex')))
        ->toThrow(ImportRejected::class, 'eigene XML-Entitäten');
});

it('refuses an Evernote file in any encoding but UTF-8 – the entity check could not read it', function (string $bytes, string $reason): void {
    expect(fn () => importAll(exportPackage($bytes, 'Verkleidet.enex')))
        ->toThrow(ImportRejected::class, $reason);
})->with([
    // Not even taken for an Evernote export – it never reaches the parser.
    'UTF-16 with BOM' => ["\xFF\xFE".mb_convert_encoding('<?xml version="1.0"?><!DOCTYPE en-export [<!ENTITY a "b">]><en-export></en-export>', 'UTF-16LE', 'UTF-8'), 'kein Export'],
    'UTF-16 without BOM' => [mb_convert_encoding('<?xml version="1.0"?><en-export></en-export>', 'UTF-16BE', 'UTF-8'), 'kein Export'],
    'UTF-7 declared' => ['<?xml version="1.0" encoding="UTF-7"?>+ADw-!DOCTYPE en-export +AFs-+ADw-!ENTITY a +ACI-b+ACI-+AD4-+AF0-+AD4-<en-export></en-export>', 'nicht in UTF-8'],
]);

it('still reads an ordinary Evernote export with or without a byte order mark', function (): void {
    $enex = "\xEF\xBB\xBF".'<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE en-export SYSTEM "http://xml.evernote.com/pub/evernote-export4.dtd"><en-export>'
        .'<note><title>Normal</title><content><![CDATA[<en-note><div>Hallo</div></en-note>]]></content></note></en-export>';

    importAll(exportPackage($enex, 'Normal.enex'));

    expect(Note::where('title', 'Normal')->exists())->toBeTrue();
});
