<?php

declare(strict_types=1);

use App\Enums\BulkAction;
use App\Enums\FileKind;
use App\Enums\FolderAudience;
use App\Enums\SyncStatus;
use App\Enums\VersionReason;
use App\Exceptions\AccessDenied;
use App\Livewire\FolderSharingDialog;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Sidebar;
use App\Livewire\Workspace;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Mention;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\Template;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Access\FolderSharing;
use App\Services\Accounts;
use App\Services\Export\PrintMarkdown;
use App\Services\Files\MediaLibrary;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Labels;
use App\Services\Notes\Mentions;
use App\Services\Notes\NoteBatch;
use App\Services\Notes\Notes;
use App\Services\Notes\TemplatePackages;
use App\Services\Search\Search;
use Livewire\Livewire;

/*
 * Who sees what. A top-level folder is for everyone, only for its owner, or
 * for chosen people reading or writing – with everything inside. Whatever
 * asks – lists, search, files, labels, the inbox, the trash – only gets what
 * the signed-in account may see; whatever writes needs write access.
 */

/** @param  array<int, bool>  $members  user id => may write */
function restrict(Folder $folder, User $owner, array $members = []): Folder
{
    $folder->forceFill(['owner_id' => $owner->id])->saveQuietly();
    app(FolderSharing::class)->update($owner, $folder, FolderAudience::Restricted, $members);

    return $folder->refresh();
}

beforeEach(function (): void {
    $this->mira = User::factory()->writer()->create(['name' => 'Mira']);
    $this->dennis = User::factory()->admin()->create(['name' => 'Dennis']);
    $this->ute = User::factory()->writer()->create(['name' => 'Ute']);

    $this->actingAs($this->mira);
    $this->diary = app(Folders::class)->create(null, 'Tagebuch');
    $this->sub = app(Folders::class)->create($this->diary->id, '2026');
    $this->secret = app(Notes::class)->create($this->sub->id, 'Geheim', 'Nur für mich #bewerbung');
    $this->secret->syncTags(['bewerbung']);
    $this->shared = app(Notes::class)->create(null, 'Einkauf', 'Milch');
    restrict($this->diary, $this->mira);
});

it('hides a private folder with everything in it – from admins too', function (): void {
    $this->actingAs($this->dennis);

    expect(Folder::find($this->diary->id))->toBeNull()
        ->and(Folder::find($this->sub->id))->toBeNull()
        ->and(Note::withTrashed()->find($this->secret->id))->toBeNull()
        ->and(Note::pluck('id')->all())->toBe([$this->shared->id])
        ->and(app(Search::class)->search('Geheim')->all())->toBe([])
        ->and(Label::names())->not->toContain('bewerbung');
    Livewire::withQueryParams(['ansicht' => 'folder:'.$this->diary->id])->test(Workspace::class)->assertSet('view', 'all');

    $this->actingAs($this->mira);
    app(FolderAccess::class)->forget();
    expect(Note::find($this->secret->id))->not->toBeNull()->and(Label::names())->toContain('bewerbung');
});

it('does not let private matches crowd out the visible ones in the search', function (): void {
    foreach (range(1, 3) as $n) {
        app(Notes::class)->create($this->sub->id, 'Milch '.$n, 'Milch');
    }
    $this->actingAs($this->dennis);

    expect(app(Search::class)->search('Milch', 2)->pluck('id')->all())->toBe([$this->shared->id]);
});

it('lets readers of a shared folder read but not change it – the editor is locked', function (): void {
    restrict($this->diary, $this->mira, [$this->ute->id => false]);
    $this->actingAs($this->ute);

    expect(Note::find($this->secret->id))->not->toBeNull();
    Livewire::test(NoteEditor::class, ['note' => $this->secret->id])->assertViewHas('payload', fn (array $payload): bool => $payload['editable'] === false);
    expect(fn () => app(Notes::class)->updateContent(Note::findOrFail($this->secret->id), markdown: 'Überschrieben'))->toThrow(AccessDenied::class)
        ->and(fn () => app(Folders::class)->create($this->diary->id, 'Neu'))->toThrow(AccessDenied::class)
        ->and(fn () => app(Folders::class)->setColor(Folder::findOrFail($this->diary->id), 'red'))->toThrow(AccessDenied::class);
    // What slips through the menus ends in a notice, not an error.
    Livewire::test(NoteList::class, ['view' => 'all', 'note' => ''])->call('togglePin', $this->secret->id)
        ->assertDispatched('access-denied', message: 'Dafür fehlen dir in diesem Ordner die Rechte – du darfst ihn nur lesen.');

    // A new note started in that folder lands at the top level instead.
    Livewire::withQueryParams(['ansicht' => 'folder:'.$this->sub->id])->test(Workspace::class)->call('createNote');
    expect(Note::latest('created_at')->first()?->folder_id)->toBeNull();
});

it('lets writers of a shared folder change its notes, but not who sees it', function (): void {
    restrict($this->diary, $this->mira, [$this->ute->id => true]);
    $this->actingAs($this->ute);

    app(Notes::class)->updateContent(Note::findOrFail($this->secret->id), markdown: 'Gemeinsam');
    expect(Note::findOrFail($this->secret->id)->markdown)->toBe('Gemeinsam')
        ->and(app(FolderSharing::class)->mayManage($this->ute, Folder::findOrFail($this->diary->id)))->toBeFalse();
    Livewire::test(FolderSharingDialog::class)->dispatch('open-sharing', id: $this->diary->id)->assertSet('folderId', null);
});

it('lets only the owner decide – and admins for folders without owner', function (): void {
    $everyone = app(Folders::class)->create(null, 'Familie');
    $everyone->forceFill(['owner_id' => null])->saveQuietly();
    $sharing = app(FolderSharing::class);

    expect($sharing->mayManage($this->dennis, $everyone))->toBeTrue()
        ->and($sharing->mayManage($this->ute, $everyone))->toBeFalse()
        ->and($sharing->mayManage($this->mira, Folder::findOrFail($this->sub->id)))->toBeFalse();

    Livewire::test(FolderSharingDialog::class)->dispatch('open-sharing', id: $this->diary->id)
        ->assertSet('mode', 'private')
        ->set('mode', 'people')->call('save')->assertSet('error', 'Wähle mindestens eine Person – oder „Nur für mich“.')
        ->set('members.'.$this->ute->id, 'read')->call('save')->assertSet('folderId', null);

    $this->actingAs($this->ute);
    expect(Note::find($this->secret->id))->not->toBeNull();
    $this->actingAs($this->dennis);
    expect(Note::find($this->secret->id))->toBeNull();
});

it('keeps the files of private notes from others – and from housekeeping that runs for them', function (): void {
    $image = StoredFile::factory()->create(['name' => 'foto.png', 'mime' => 'image/png', 'created_at' => now()->subDay()]);
    StoredFile::disk()->put($image->path(), 'png');
    app(Notes::class)->updateContent($this->secret, markdown: '![Foto](bild:'.$image->id.')');

    $this->actingAs($this->dennis);
    $this->get(route('files.show', $image->id))->assertNotFound();
    expect(app(MediaLibrary::class)->files()->pluck('file.id')->all())->not->toContain($image->id);

    // Cleaning up for Dennis must not take the image for unused.
    app(Housekeeping::class)->pruneFiles(0);
    expect(StoredFile::find($image->id))->not->toBeNull();

    $this->actingAs($this->mira);
    app(FolderAccess::class)->forget();
    $this->get(route('files.show', $image->id))->assertOk();
});

it('calls nobody into a note they cannot see, and drops mentions that became private', function (): void {
    $mentions = app(Mentions::class);
    expect($mentions->call($this->secret, $this->mira->id, $this->ute->id))->toBeFalse();

    $open = app(Notes::class)->create(null, 'Offen', 'Hallo');
    expect($mentions->call($open, $this->mira->id, $this->ute->id))->toBeTrue();
    $open->forceFill(['folder_id' => $this->diary->id])->save();

    $this->actingAs($this->ute);
    expect($mentions->inbox($this->ute->id))->toHaveCount(0)
        ->and($mentions->unseenCount($this->ute->id))->toBe(0)
        ->and(Mention::count())->toBe(1);
});

it('keeps privacy when folders move', function (): void {
    // Out of the private folder to the top level: still private.
    app(Folders::class)->move(Folder::findOrFail($this->sub->id), null);
    $this->actingAs($this->dennis);
    app(FolderAccess::class)->forget();
    expect(Folder::find($this->sub->id))->toBeNull()->and(Note::find($this->secret->id))->toBeNull();

    // Into a folder for everyone: from then on it is that folder's.
    $this->actingAs($this->mira);
    $family = app(Folders::class)->create(null, 'Familie');
    app(Folders::class)->move(Folder::findOrFail($this->sub->id), $family->id);
    $this->actingAs($this->dennis);
    app(FolderAccess::class)->forget();
    expect(Note::find($this->secret->id))->not->toBeNull();
});

it('empties only the trash someone may change, and purges everyone\'s after the period', function (): void {
    restrict($this->diary, $this->mira, [$this->ute->id => false]);
    app(Notes::class)->trash($this->secret);

    $this->actingAs($this->ute);
    app(Housekeeping::class)->emptyTrash();
    expect(Note::withTrashed()->find($this->secret->id))->not->toBeNull();

    $this->travel(400)->days();
    app(Housekeeping::class)->purgeOldTrash(30);
    expect(FolderAccess::unrestricted(fn () => Note::withTrashed()->find($this->secret->id)))->toBeNull();
});

it('takes private folders along when an account goes – shared ones pass to someone who sees them', function (): void {
    $project = app(Folders::class)->create(null, 'Projekt');
    $plan = app(Notes::class)->create($project->id, 'Plan');
    restrict($project, $this->mira, [$this->ute->id => true]);

    $this->actingAs($this->dennis);
    app(Accounts::class)->remove($this->mira);

    FolderAccess::unrestricted(function (): void {
        expect(Folder::withTrashed()->find($this->diary->id))->toBeNull()
            ->and(Note::withTrashed()->find($this->secret->id))->toBeNull();
    });
    $this->actingAs($this->ute);
    app(FolderAccess::class)->forget();
    expect(Folder::find($project->id)?->owner_id)->toBe($this->ute->id)
        ->and(Note::find($plan->id))->not->toBeNull();
});

it('creates a label once even when only private notes of others carry it', function (): void {
    $this->actingAs($this->ute);

    $note = app(Notes::class)->create(null, 'Brief', tags: ['bewerbung']);

    expect($note->tags())->toBe(['bewerbung'])
        ->and(FolderAccess::unrestricted(fn () => Label::count()))->toBe(1);
});

it('renames and deletes labels only on notes one may change – the others keep theirs', function (): void {
    $open = app(Notes::class)->create(null, 'Bewerbung Stadtwerke', tags: ['bewerbung']);
    restrict($this->diary, $this->mira, [$this->ute->id => false]);
    $this->actingAs($this->ute);

    expect(fn () => app(Notes::class)->setTags(Note::findOrFail($this->secret->id), []))->toThrow(AccessDenied::class);
    app(Labels::class)->rename('bewerbung', 'jobs');
    expect($open->refresh()->tags())->toBe(['jobs'])
        ->and(Note::findOrFail($this->secret->id)->tags())->toBe(['bewerbung']);

    app(Labels::class)->delete('jobs');
    expect(Label::names())->not->toContain('jobs')->and(Label::names())->toContain('bewerbung');
});

it('changes a selection all at once or not at all', function (): void {
    restrict($this->diary, $this->mira, [$this->ute->id => false]);
    $this->actingAs($this->ute);

    expect(fn () => app(NoteBatch::class)->apply(BulkAction::Trash, [$this->shared->id, $this->secret->id]))
        ->toThrow(AccessDenied::class, '1 der gewählten Notizen liegt in einem Ordner, den du nur lesen darfst');
    expect(Note::find($this->shared->id))->not->toBeNull();
});

it('keeps what was written offline when the folder became read-only or private meanwhile', function (): void {
    restrict($this->diary, $this->mira, [$this->ute->id => true]);
    $this->actingAs($this->ute);
    $note = Note::findOrFail($this->secret->id);
    $family = app(Folders::class)->create(null, 'Familie');
    $gone = app(Folders::class)->create(null, 'Weg');
    app(Folders::class)->deleteForever($gone);
    restrict($this->diary, $this->mira, [$this->ute->id => false]);
    app(FolderAccess::class)->forget();

    $results = $this->postJson(route('offline.sync'), ['changes' => [
        ['id' => $note->id, 'base' => $note->revision, 'title' => $note->title, 'markdown' => 'Unterwegs ergänzt', 'tags' => [], 'folderId' => $this->sub->id, 'created' => false],
        ['id' => 'nt_imzugprivat', 'base' => 0, 'title' => 'Privat', 'markdown' => 'Nur fürs Tagebuch', 'tags' => [], 'folderId' => $this->sub->id, 'created' => true],
        ['id' => 'nt_imzugweg', 'base' => 0, 'title' => 'Ohne Ordner', 'markdown' => 'Ordner gelöscht', 'tags' => [], 'folderId' => $gone->id, 'created' => true],
        ['id' => 'nt_imzugfamilie', 'base' => 0, 'title' => 'Familie', 'markdown' => 'Für alle', 'tags' => [], 'folderId' => $family->id, 'created' => true],
    ]])->assertOk()->json('results');

    expect(array_column($results, 'status'))->toBe([SyncStatus::Conflict->value, SyncStatus::Missing->value, SyncStatus::Created->value, SyncStatus::Created->value])
        ->and($note->refresh()->markdown)->toBe('Nur für mich #bewerbung')
        ->and(NoteVersion::where('note_id', $note->id)->where('reason', VersionReason::Offline)->value('markdown'))->toBe('Unterwegs ergänzt')
        ->and(Note::findOrFail('nt_imzugweg')->folder_id)->toBeNull()
        ->and(Note::findOrFail('nt_imzugfamilie')->folder_id)->toBe($family->id);
});

/** The notes in a downloaded backup, by title. */
function titlesInBackup(string $zipBytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'backup');
    file_put_contents($path, $zipBytes);
    $zip = new ZipArchive;
    $zip->open($path);
    $data = json_decode((string) $zip->getFromName('notizen.json'), true);
    $zip->close();
    unlink($path);

    return array_column($data['notizen'] ?? $data['notes'] ?? [], 'titel') ?: array_column($data['notizen'] ?? $data['notes'] ?? [], 'title');
}

it('backs up what the person sees – and the whole instance for admins, noted with when and by whom', function (): void {
    $this->actingAs($this->dennis);
    expect(titlesInBackup($this->get(route('backup'))->assertOk()->streamedContent()))->not->toContain('Geheim');

    $full = $this->get(route('backup.instance'))->assertOk();
    expect($full->headers->get('Content-Disposition'))->toContain('snowfox-notes-instanz-')
        ->and(titlesInBackup($full->streamedContent()))->toContain('Geheim');
    $this->get(route('settings', ['bereich' => 'backup']))->assertSee('von Dennis');

    $this->actingAs($this->ute);
    $this->get(route('backup.instance'))->assertForbidden();
});

it('says in the sidebar who sees a folder – and the menu what one may do with it', function (): void {
    $shop = restrict(app(Folders::class)->create(null, 'Laden'), $this->mira, [$this->ute->id => false]);

    Livewire::test(Sidebar::class)
        ->assertSeeHtml('title="Nur für dich"')
        ->assertSeeHtml('title="Für dich und 1 weitere Person"');

    $this->actingAs($this->ute);
    Livewire::test(Sidebar::class)
        ->assertSeeHtml('title="Mit dir geteilt von Mira – nur zum Lesen"')
        ->assertDontSee('Tagebuch')
        // The folder menu (@js writes quotes as \u0022) – Ute reads Laden but may neither change nor share it.
        ->assertSeeHtml('\u0022id\u0022:\u0022'.$shop->id.'\u0022')
        ->assertSeeHtml('\u0022writable\u0022:false,\u0022canShare\u0022:false');
});

it('opens no private file through a reference in a note of one\'s own', function (): void {
    $image = StoredFile::factory()->create(['name' => 'foto.png', 'mime' => 'image/png']);
    StoredFile::disk()->put($image->path(), 'png');
    $pdf = StoredFile::factory()->create(['name' => 'vertrag.pdf', 'mime' => 'application/pdf', 'kind' => FileKind::Pdf]);
    StoredFile::disk()->put($pdf->path(), '%PDF');
    app(Notes::class)->updateContent($this->secret, markdown: '![Foto](bild:'.$image->id.') [Vertrag](datei:'.$pdf->id.')');

    $this->actingAs($this->ute);
    app(FolderAccess::class)->forget();
    expect(fn () => app(Notes::class)->create(null, 'Meins', '![x](bild:'.$image->id.')'))->toThrow(AccessDenied::class)
        ->and(fn () => app(Notes::class)->updateContent($this->shared, markdown: 'Milch [x](datei:'.$pdf->id.')'))->toThrow(AccessDenied::class)
        ->and(fn () => app(Notes::class)->createPdf($pdf, null, 1))->toThrow(AccessDenied::class);
    $this->get(route('files.show', $image->id))->assertNotFound();
    $this->get(route('files.show', $pdf->id))->assertNotFound();
    // Not even whether it exists, or its name in print.
    $this->getJson(route('files.status', $image->id))->assertJson(['exists' => false]);
    $print = app(PrintMarkdown::class)->html('[Anhang](datei:'.$pdf->id.')');
    expect($print)->not->toContain('vertrag.pdf')->not->toContain($pdf->id);

    // Files one can see may be referenced anywhere.
    $own = StoredFile::factory()->create(['name' => 'eigen.png', 'mime' => 'image/png']);
    $note = app(Notes::class)->create(null, 'Eigenes', '![x](bild:'.$own->id.')');
    expect($note->markdown)->toContain($own->id);
});

it('lets a template carry the files its author shared with it', function (): void {
    $image = StoredFile::factory()->create(['name' => 'logo.png', 'mime' => 'image/png']);
    app(Notes::class)->updateContent($this->secret, markdown: '![Logo](bild:'.$image->id.')');
    Template::forceCreate(['name' => 'Brief', 'title' => 'Brief', 'markdown' => '![Logo](bild:'.$image->id.')']);

    $this->actingAs($this->ute);
    app(FolderAccess::class)->forget();
    $note = app(Notes::class)->create(null, 'Brief', '![Logo](bild:'.$image->id.')');

    expect($note->markdown)->toContain($image->id);
});

it('lets no template package open a file it does not bring along', function (): void {
    $image = StoredFile::factory()->create(['name' => 'geheim.png', 'mime' => 'image/png']);
    app(Notes::class)->updateContent($this->secret, markdown: '![Geheim](bild:'.$image->id.')');

    // Someone who may not see the file builds a package that names it – and puts it in.
    $this->actingAs($this->ute);
    app(FolderAccess::class)->forget();
    app(TemplatePackages::class)->installManifest([
        'format' => 'snowfox-vorlagen', 'version' => 1, 'id' => 'x.trick', 'name' => 'Trick',
        'templates' => [['key' => 'a', 'name' => 'Trick', 'markdown' => 'Bild: ![Geheim](bild:'.$image->id.')']],
    ], fn (string $id): ?array => null);

    expect(Template::where('name', 'Trick')->value('markdown'))->toBe('Bild: Geheim')
        ->and(fn () => app(Notes::class)->create(null, 'Meins', '![x](bild:'.$image->id.')'))->toThrow(AccessDenied::class);
    $this->get(route('files.show', $image->id))->assertNotFound();
});

it('counts a template only for exactly the file it shows', function (): void {
    $image = StoredFile::factory()->create(['name' => 'foto.png', 'mime' => 'image/png']);
    app(Notes::class)->updateContent($this->secret, markdown: '![Foto](bild:'.$image->id.')');
    // A template showing a file whose id merely begins like this one.
    Template::forceCreate(['name' => 'Ähnlich', 'title' => 'Ähnlich', 'markdown' => '![x](bild:'.$image->id.'x)']);

    $this->actingAs($this->ute);
    app(FolderAccess::class)->forget();
    expect(fn () => app(Notes::class)->create(null, 'Meins', '![x](bild:'.$image->id.')'))->toThrow(AccessDenied::class);
});
