<?php

declare(strict_types=1);

use App\Enums\FolderAudience;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Sidebar;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\Template;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Backup\BackupExport;
use App\Services\Backup\LegacyImport;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Notes;
use App\Services\Notes\Templates;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/*
 * Templates: of one note or of a whole folder, saved from the note or the
 * sidebar, used from the plus menu, kept in Einstellungen → Vorlagen – with
 * a folder to go to, placeholders, and content to change in place.
 */

beforeEach(function (): void {
    $this->signIn();
    $this->travelTo(now()->setDate(2026, 8, 24)->setTime(9, 0));
});

it('saves a note as template – and asks before it replaces one of the same name', function (): void {
    $note = app(Notes::class)->create(null, 'Tagebuch {{datum}}', 'Heute war …', ['journal']);

    $editor = Livewire::test(NoteEditor::class, ['note' => $note->id]);
    expect($editor->call('saveAsTemplate', 'Tagebuch')->effects['returns'][0])->toBe('saved');

    app(Notes::class)->updateContent($note, 'Neu: Heute war …');
    expect($editor->call('saveAsTemplate', 'tagebuch')->effects['returns'][0])->toBe('exists')
        ->and(Template::sole()->markdown)->toBe('Heute war …');
    $editor->call('saveAsTemplate', 'tagebuch', true);
    expect(Template::sole())->name->toBe('Tagebuch')->markdown->toBe('Neu: Heute war …')->tags->toBe(['journal']);
});

it('puts notes of a template into its folder – created where missing, placeholders filled', function (): void {
    $template = Template::create(['name' => 'Tagebuch', 'title' => '{{wochentag}}, {{datum}}', 'markdown' => 'KW {{kw}}', 'tags' => ['journal'], 'folder' => 'Journal/{{jahr}}']);

    Livewire::test(NoteList::class, ['view' => 'all', 'note' => ''])->call('fromTemplate', $template->id);
    Livewire::test(NoteList::class, ['view' => 'all', 'note' => ''])->call('fromTemplate', $template->id);

    $notes = Note::where('title', 'Montag, 24. August 2026')->get();
    $year = Folder::where('name', '2026')->sole();
    expect($notes)->toHaveCount(2)
        ->and($notes->pluck('folder_id')->unique()->all())->toBe([$year->id])
        ->and($year->parent->name)->toBe('Journal')
        ->and(Folder::where('name', 'Journal')->count())->toBe(1)
        ->and($notes->first()->markdown)->toBe('KW 35')
        ->and($notes->first()->tags())->toBe(['journal']);
});

it('leaves someone else’s folder of that name alone – the note starts where a blank one would', function (): void {
    $owner = User::factory()->writer()->create();
    $this->actingAs($owner);
    $journal = app(Folders::class)->create(null, 'Journal');
    $journal->forceFill(['owner_id' => $owner->id])->saveQuietly();
    app(FolderSharing::class)->update($owner, $journal, FolderAudience::Restricted, [$this->user->id => false]);
    $this->actingAs($this->user);

    $template = Template::create(['name' => 'Tagebuch', 'title' => 'Heute', 'folder' => 'Journal']);
    $note = app(Templates::class)->use($template, null);

    expect($note->folder_id)->toBeNull();
});

it('turns a folder into a structure and creates it anew – subfolders, notes, links between them, files', function (): void {
    $image = $this->post(route('files.store'), ['file' => UploadedFile::fake()->image('board.png', 2, 2), 'kind' => 'image'])->json('id');
    $sprint = app(Folders::class)->create(null, 'Sprint');
    app(Folders::class)->setIcon($sprint, 'clock');
    $retro = app(Folders::class)->create($sprint->id, 'Retro');
    app(Folders::class)->create($sprint->id, 'Notizen');
    $plan = app(Notes::class)->create($sprint->id, 'Planung KW {{kw}}', "Ziel\n\n![Board](bild:{$image})", ['sprint']);
    app(Notes::class)->create($retro->id, 'Retro', 'Zur [['.$plan->id.'|Planung]]');

    $sidebar = Livewire::test(Sidebar::class);
    expect($sidebar->call('saveFolderAsTemplate', $sprint->id, 'Sprint')->effects['returns'][0])->toBe('saved');
    $template = Template::sole();
    $template->update(['folder' => 'Sprint KW {{kw}}']);
    expect($template->isStructure())->toBeTrue()
        ->and($template->structure['notes'])->toHaveCount(2)
        ->and($sidebar->call('saveFolderAsTemplate', $sprint->id, 'sprint')->effects['returns'][0])->toBe('exists');

    // The original goes – the template keeps the image alive.
    app(Folders::class)->deleteForever($sprint);
    $this->travel(2)->hours();
    app(Housekeeping::class)->pruneFiles(0);
    expect(StoredFile::whereKey($image)->exists())->toBeTrue();

    $first = app(Templates::class)->use($template->refresh(), null);
    $root = Folder::where('name', 'Sprint KW 35')->sole();
    $newPlan = Note::where('title', 'Planung KW 35')->sole();
    $newRetro = Note::where('title', 'Retro')->sole();
    expect($first->id)->toBe($newPlan->id)
        ->and($root->icon)->toBe('clock')
        ->and($root->children->pluck('name')->sort()->values()->all())->toBe(['Notizen', 'Retro'])
        ->and($newPlan->folder_id)->toBe($root->id)
        ->and($newPlan->markdown)->toContain('(bild:'.$image.')')
        ->and($newPlan->tags())->toBe(['sprint'])
        ->and($newRetro->folder->name)->toBe('Retro')
        ->and($newRetro->markdown)->toBe('Zur [['.$newPlan->id.'|Planung]]');
});

it('lets the gallery describe a template and change its content in a note of its own', function (): void {
    $template = Template::create(['name' => 'Protokoll', 'title' => 'Meeting {{datum}}', 'markdown' => 'Teilnehmer:']);

    Livewire::test(TemplateGallery::class)
        ->assertSee('Protokoll')
        ->call('edit', $template->id)
        ->set('name', 'Meeting-Protokoll')
        ->set('description', 'Für jedes Treffen.')
        ->set('group', 'Arbeit')
        ->set('folder', ' Arbeit / Meetings ')
        ->call('save')
        ->assertSee('Arbeit')
        ->assertSee('Für jedes Treffen.');
    expect($template->refresh())->name->toBe('Meeting-Protokoll')->folder->toBe('Arbeit/Meetings');

    Livewire::test(TemplateGallery::class)->call('editContent', $template->id)->assertRedirectContains('notiz=');
    $draft = Note::findOrFail($template->refresh()->draft_note_id);
    expect($draft->title)->toBe('Meeting {{datum}}');

    app(Notes::class)->updateContent($draft, "Teilnehmer:\n\nBeschlüsse:");
    Livewire::test(NoteEditor::class, ['note' => $draft->id])
        ->assertSee('Du bearbeitest die Vorlage „Meeting-Protokoll“.')
        ->call('applyTemplateDraft')
        ->assertRedirectContains('ansicht=templates');
    expect($template->refresh())->markdown->toBe("Teilnehmer:\n\nBeschlüsse:")->draft_note_id->toBeNull()
        ->and(Note::withTrashed()->whereKey($draft->id)->exists())->toBeFalse();

    $draft = app(Templates::class)->edit($template);
    app(Notes::class)->updateContent($draft, 'Verworfen');
    Livewire::test(NoteEditor::class, ['note' => $draft->id])->call('discardTemplateDraft');
    expect($template->refresh()->markdown)->toBe("Teilnehmer:\n\nBeschlüsse:")
        ->and(Note::withTrashed()->whereKey($draft->id)->exists())->toBeFalse();

    Livewire::test(TemplateGallery::class)->call('delete', $template->id)->assertSee('gelöscht');
    expect(Template::count())->toBe(0);
});

it('shows the gallery to everyone who writes, not to readers – old links to the settings find it', function (): void {
    $this->get(route('home', ['ansicht' => 'templates']))->assertOk()->assertSee('Meine Vorlagen');
    $this->get(route('settings', ['bereich' => 'templates']))->assertRedirect(route('home', ['ansicht' => 'templates']));

    $this->actingAs(User::factory()->reader()->create());
    $this->get(route('home', ['ansicht' => 'templates']))->assertOk()->assertDontSee('Meine Vorlagen');
    $template = Template::create(['name' => 'Bleibt']);
    Livewire::test(TemplateGallery::class)->call('delete', $template->id)->assertForbidden();
    expect(Template::whereKey($template->id)->exists())->toBeTrue();
});

it('hands the list menu its templates, structures marked', function (): void {
    Template::create(['name' => 'Notiz']);
    Template::create(['name' => 'Projekt', 'structure' => ['folders' => [], 'notes' => []]]);

    Livewire::test(NoteList::class, ['view' => 'all', 'note' => ''])
        ->assertViewHas('templates', fn ($templates): bool => $templates->pluck('structure', 'name')->all() === ['Notiz' => false, 'Projekt' => true]);
});

it('takes templates with their gallery details through the backup', function (): void {
    Template::create([
        'name' => 'Projekt', 'description' => 'Für jedes Projekt', 'category' => 'Arbeit', 'folder' => 'Projekt {{jahr}}',
        'structure' => ['folders' => [['path' => [], 'icon' => '']], 'notes' => [['key' => 'a', 'path' => [], 'title' => 'Start', 'markdown' => 'Los', 'tags' => []]]],
    ]);
    $json = app(BackupExport::class)->json();
    Template::query()->delete();

    $path = tempnam(sys_get_temp_dir(), 'backup');
    file_put_contents($path, $json);
    app(LegacyImport::class)->fromPath($path);
    unlink($path);

    expect(Template::sole())
        ->description->toBe('Für jedes Projekt')
        ->category->toBe('Arbeit')
        ->folder->toBe('Projekt {{jahr}}')
        ->and(Template::sole()->structure['notes'][0]['title'])->toBe('Start');
});

it('shows each template as the page it makes – placeholders filled, raw HTML kept out', function (): void {
    Template::create(['name' => 'Tagebuch', 'title' => '{{wochentag}}', 'markdown' => "**{{datum}}**\n\n- [ ] \n\n<script>alert(1)</script>"]);

    Livewire::test(TemplateGallery::class)
        ->assertSeeHtml('<strong>24. August 2026</strong>')
        ->assertSee('Montag')
        ->assertSeeHtml('type="checkbox"')
        ->assertDontSeeHtml('<script>alert(1)</script>');
});
