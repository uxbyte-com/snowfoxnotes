<?php

declare(strict_types=1);

use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Settings;
use App\Livewire\Settings\DataPanel;
use App\Livewire\Settings\SystemPanel;
use App\Livewire\Sidebar;
use App\Livewire\Workspace;
use App\Models\Annotation;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Backup\BackupExport;
use App\Services\Backup\LegacyImport;
use App\Services\Export\PrintMarkdown;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;
use App\Support\AppIcons;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->signIn();
});

it('reads a backup back in', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $note = app(Notes::class)->create($folder->id, 'Plan', 'Text mit **fett**', ['wichtig']);
    Annotation::create(['note_id' => $note->id, 'page' => 2, 'strokes' => [['points' => [0.1, 0.2, 0.5]]], 'comments' => []]);
    $json = app(BackupExport::class)->json();

    // Everything gone – and back from the backup.
    app(Folders::class)->deleteForever($folder);
    expect(Note::withTrashed()->count())->toBe(0);

    expect(app(LegacyImport::class)->fromJson($json)->notes)->toBe(1);
    $restored = Note::findOrFail($note->id);
    expect($restored->markdown)->toBe('Text mit **fett**')
        ->and($restored->tags())->toBe(['wichtig'])
        ->and($restored->folder_id)->toBe($folder->id)
        ->and(Annotation::where('note_id', $note->id)->count())->toBe(1);
});

it('reads an old backup with notebooks and embedded images', function (): void {
    $png = 'data:image/png;base64,'.base64_encode((string) file_get_contents(base_path('public/icon-192.png')));

    app(LegacyImport::class)->fromJson((string) json_encode([
        'format' => 'notizen-export', 'version' => 1,
        'notebooks' => [['id' => 'nb_alt1', 'name' => 'Privat', 'color' => 'red']],
        'folders' => [['id' => 'fd_alt1', 'notebookId' => 'nb_alt1', 'name' => 'Rezepte']],
        'notes' => [['id' => 'nt_alt1', 'folderId' => 'fd_alt1', 'title' => 'Suppe', 'markdown' => '![](bild:bi_alt1)', 'tags' => ['essen'], 'createdAt' => 1700000000000, 'updatedAt' => 1700000000000]],
        'images' => ['bi_alt1' => ['data' => $png, 'mime' => 'image/png', 'width' => 192, 'height' => 192]],
        'versions' => ['nt_alt1' => [['at' => 1690000000000, 'title' => 'Suppe', 'markdown' => 'früher']]],
    ]));

    expect(Folder::find('fd_alt1')?->parent_id)->toBe('nb_alt1')
        ->and(Folder::find('nb_alt1')?->color)->toBe('red')
        ->and(Note::findOrFail('nt_alt1')->versions()->count())->toBe(1)
        // 1700000000000 ms is 22:13:20 UTC – stored as wall-clock time in the app's zone (Europe/Berlin).
        ->and(DB::table('notes')->where('id', 'nt_alt1')->value('created_at'))->toStartWith('2023-11-14 23:13:20');
    $this->get(route('files.show', 'bi_alt1'))->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('escapes HTML from the note in the print view', function (): void {
    $html = app(PrintMarkdown::class)->html('Hallo <img src=x onerror=alert(1)> ==markiert== [x](javascript:alert(1))');

    expect($html)->not->toContain('<img')
        ->toContain('&lt;img')
        ->toContain('<mark>markiert</mark>')
        ->not->toContain('href="javascript:');
});

it('prints the day of a task as the calendar names it', function (): void {
    $this->travelTo('2026-11-04 10:00');

    expect(app(PrintMarkdown::class)->html('- [ ] Angebot >2026-11-12 und =>2026-11-13'))
        ->toContain('Angebot <span class="day">12. Nov</span>')
        ->toContain('=&gt;2026-11-13');
});

it('prints a block to reveal open, under its title', function (): void {
    $html = app(PrintMarkdown::class)->html("> [!spoiler]- Hauptstadt?\n> Canberra");

    expect($html)->toContain('<blockquote>')
        ->toContain('<strong>Hauptstadt?</strong>')
        ->toContain('Canberra')
        ->not->toContain('[!spoiler]');
});

it('renders every page', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $note = app(Notes::class)->create($folder->id, 'Plan', 'Inhalt [[nt_fehlt|Weg]]');

    $this->get('/')->assertOk()->assertSee('Alle Notizen');
    $this->get('/?ansicht=folder:'.$folder->id.'&notiz='.$note->id)->assertOk()->assertSee('Plan');
    $this->get(route('settings'))->assertOk()->assertSee('Einstellungen');
    $this->get(route('offline.shell'))->assertOk()->assertSee('offlineApp');
    $this->get(route('export.markdown', $note->id))->assertOk()->assertSee('title: "Plan"', false);
    $this->get(route('manifest', 'teal'))->assertOk()->assertJsonPath('icons.0.src', asset('icon-192-teal.png').'?v='.AppIcons::versions()['teal']);
});

it('serves the service worker from the app root with version and base filled in', function (): void {
    $public = sys_get_temp_dir().'/public-'.bin2hex(random_bytes(4));
    mkdir($public.'/build', 0775, true);
    file_put_contents($public.'/build/sw.js', "const VERSION = '__VERSION__'\nconst BASE = '__BASE__'");
    file_put_contents($public.'/build/manifest.json', '{}');
    $this->app->usePublicPath($public);

    $script = $this->get(route('sw'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
        ->assertHeader('Service-Worker-Allowed', '/')
        ->getContent();

    expect($script)->toBe("const VERSION = '".substr(md5('{}'), 0, 12)."'\nconst BASE = '".url('/')."'");
    array_map(unlink(...), [$public.'/build/sw.js', $public.'/build/manifest.json']);
    rmdir($public.'/build');
    rmdir($public);
});

it('answers 404 for the service worker until it is built', function (): void {
    $this->app->usePublicPath(sys_get_temp_dir().'/no-build-'.bin2hex(random_bytes(4)));

    $this->get(route('sw'))->assertNotFound();
});

it('lists, searches and edits notes through the components', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $note = app(Notes::class)->create($folder->id, 'Plan', 'Inhalt [[nt_fehlt|Weg]]');

    Livewire::test(Sidebar::class, ['view' => 'all'])->assertSee('Arbeit');
    Livewire::test(NoteList::class, ['view' => 'folder:'.$folder->id, 'note' => ''])
        ->assertSee('Plan')
        ->set('search', 'Inhalt')->assertSee('Plan')
        ->set('search', 'gibtsnicht')->assertSee('Keine Treffer');
    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->assertSet('title', 'Plan')
        ->call('saveContent', 'Neuer Inhalt', $note->revision)
        ->assertReturned(['revision' => $note->revision + 1, 'conflict' => false])
        ->call('addTag', 'Neu Label')
        ->set('title', 'Plan 2');

    expect($note->fresh())
        ->title->toBe('Plan 2')
        ->tags()->toBe(['neu-label']);
});

it('opens a note and drops it into the trash', function (): void {
    $note = app(Notes::class)->create(null, 'Plan');

    Livewire::test(Workspace::class)
        ->call('openNote', $note->id)->assertSet('note', $note->id)
        ->call('drop', 'note', $note->id, 'trash')->assertSet('note', '');

    expect(Note::onlyTrashed()->whereKey($note->id)->exists())->toBeTrue();
});

it('shows the settings panels and falls back to a known category', function (): void {
    Livewire::test(DataPanel::class)->call('setTrashDays', 90)->assertSee('90 Tage');
    Livewire::test(SystemPanel::class)->assertSee('Laufende Fassung');
    Livewire::test(Settings::class)
        ->call('show', 'data')->assertSet('category', 'data')->assertSeeLivewire(DataPanel::class)
        ->call('show', 'system')->assertSeeLivewire(SystemPanel::class)
        ->call('show', 'appearance')->assertSet('category', 'appearance')
        ->call('show', 'gibtsnicht')->assertSet('category', 'account');
});

it('round-trips the ZIP backup with its files through notes:import', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $id = $this->post(route('files.store'), ['file' => UploadedFile::fake()->createWithContent('liste.txt', 'Milch, Brot'), 'kind' => 'attachment'])
        ->assertCreated()->json('id');
    $note = app(Notes::class)->create($folder->id, 'Einkauf', 'Siehe [liste.txt](datei:'.$id.')');

    $zipPath = tempnam(sys_get_temp_dir(), 'backup');
    file_put_contents($zipPath, $this->get(route('backup'))->assertOk()->streamedContent());
    $zip = new ZipArchive;
    $zip->open($zipPath);
    expect($zip->locateName('notizen.json'))->not->toBeFalse()
        ->and($zip->locateName('LIESMICH.txt'))->not->toBeFalse()
        ->and($zip->getFromName('dateien/'.$id.'__liste.txt'))->toBe('Milch, Brot');
    $zip->close();

    // Everything gone – and back from the archive. (Fresh uploads are spared by the cleanup for a while.)
    $this->travel(2)->hours();
    app(Folders::class)->deleteForever($folder);
    expect(StoredFile::whereKey($id)->exists())->toBeFalse();
    $this->artisan('notes:import', ['file' => $zipPath])->assertSuccessful();

    expect(Note::findOrFail($note->id)->markdown)->toBe('Siehe [liste.txt](datei:'.$id.')')
        ->and(StoredFile::disk()->get(StoredFile::findOrFail($id)->path()))->toBe('Milch, Brot');
    @unlink($zipPath);
});

it('keeps notes changed after the backup when reading it back in', function (): void {
    $this->freezeTime();
    $note = app(Notes::class)->create(null, 'Plan', 'Stand der Sicherung');
    $json = app(BackupExport::class)->json();

    $this->travel(1)->minutes();
    app(Notes::class)->updateContent($note->fresh(), markdown: 'Neuer als die Sicherung');
    app(LegacyImport::class)->fromJson($json);

    expect($note->fresh()->markdown)->toBe('Neuer als die Sicherung');
});

it('keeps the mark of AI text through a backup', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $marked = app(Notes::class)->create($folder->id, 'Entwurf', 'Vom AI-Assistant');
    app(Notes::class)->markAiText($marked);
    $plain = app(Notes::class)->create($folder->id, 'Eigenes', 'Selbst geschrieben');

    $zipPath = tempnam(sys_get_temp_dir(), 'backup');
    file_put_contents($zipPath, $this->get(route('backup'))->assertOk()->streamedContent());
    $this->travel(2)->hours();
    app(Folders::class)->deleteForever($folder);
    $this->artisan('notes:import', ['file' => $zipPath])->assertSuccessful();

    expect(Note::findOrFail($marked->id)->ai_text_at)->not->toBeNull()
        ->and(Note::findOrFail($plain->id)->ai_text_at)->toBeNull();
    @unlink($zipPath);
});
