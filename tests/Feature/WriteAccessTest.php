<?php

declare(strict_types=1);

use App\Enums\BulkAction;
use App\Enums\FolderAudience;
use App\Enums\Role;
use App\Exceptions\AccessDenied;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Sidebar;
use App\Livewire\Workspace;
use App\Models\Annotation;
use App\Models\Folder;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Template;
use App\Models\User;
use App\Policies\FolderPolicy;
use App\Policies\NotePolicy;
use App\Services\Access\FolderAccess;
use App\Services\Access\FolderSharing;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\ToolRegistry;
use App\Services\Mcp\AccessTokens;
use App\Services\Notes\Folders;
use App\Services\Notes\Labels;
use App\Services\Notes\NoteBatch;
use App\Services\Notes\Notes;
use App\Services\Notes\PdfNotes;
use App\Services\Notes\Templates;
use App\Settings\InstanceSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/*
 * Whatever writes is checked by a policy, at the one place that does it. Mira
 * owns a private folder and lets Ute read and Lea write; Tom is not let in,
 * and neither is Ada, though she is an admin. Rea may write there, but her
 * role says she only reads.
 *
 * Refused means nothing changed at all: every refusal compares all the data.
 */

/** Everything a change could touch, past the scopes. */
function everything(): string
{
    return (string) json_encode(collect(['notes', 'folders', 'note_label', 'note_versions', 'annotations', 'folder_shares', 'labels', 'templates'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->get()->sortBy(fn (object $row): string => (string) json_encode($row))->values()]));
}

function theNote(string $id): Note
{
    return FolderAccess::unrestricted(fn (): Note => Note::withTrashed()->with('labels')->findOrFail($id));
}

function theFolder(string $id): Folder
{
    return FolderAccess::unrestricted(fn (): Folder => Folder::withTrashed()->findOrFail($id));
}

dataset('changes to a note', [
    'new text' => [fn (Notes $notes, Note $note) => $notes->updateContent($note, markdown: 'Anders')],
    'long new text, which would leave a version' => [fn (Notes $notes, Note $note) => $notes->updateContent($note, markdown: str_repeat('Ganz anders. ', 80))],
    'new title' => [fn (Notes $notes, Note $note) => $notes->updateContent($note, title: 'Anders')],
    'from the editor' => [fn (Notes $notes, Note $note) => $notes->saveFromEditor($note, 'Anders', $note->revision)],
    'from the editor, in conflict' => [fn (Notes $notes, Note $note) => $notes->saveFromEditor($note, 'Anders', $note->revision + 5)],
    'appended' => [fn (Notes $notes, Note $note) => $notes->append($note, 'Dazu')],
    'labels' => [fn (Notes $notes, Note $note) => $notes->setTags($note, ['neu'])],
    'day' => [fn (Notes $notes, Note $note) => $notes->setDate($note, '2026-12-24')],
    'pin toggled' => [fn (Notes $notes, Note $note) => $notes->togglePinned($note)],
    'pinned' => [fn (Notes $notes, Note $note) => $notes->setPinned($note, true)],
    'trashed' => [fn (Notes $notes, Note $note) => $notes->trash($note)],
    'deleted for good' => [fn (Notes $notes, Note $note) => $notes->deleteForever($note)],
    'version brought back' => [fn (Notes $notes, Note $note) => $notes->restoreVersion($note, $note->versions()->firstOrFail())],
    'history cleared' => [fn (Notes $notes, Note $note) => $notes->clearVersions($note)],
    'duplicated' => [fn (Notes $notes, Note $note) => $notes->duplicate($note)],
]);

dataset('changes to a folder', [
    'subfolder' => [fn (Folders $folders, Folder $folder) => $folders->create($folder->id, 'Neu')],
    'path of subfolders' => [fn (Folders $folders, Folder $folder) => $folders->findOrCreatePath($folder->id, ['Neu', 'Tiefer'])],
    'renamed' => [fn (Folders $folders, Folder $folder) => $folders->rename($folder, 'Anders')],
    'colour' => [fn (Folders $folders, Folder $folder) => $folders->setColor($folder, 'red')],
    'icon' => [fn (Folders $folders, Folder $folder) => $folders->setIcon($folder, 'pin')],
    'trashed' => [fn (Folders $folders, Folder $folder) => $folders->trash($folder)],
    'deleted for good' => [fn (Folders $folders, Folder $folder) => $folders->deleteForever($folder)],
]);

beforeEach(function (): void {
    $this->mira = User::factory()->writer()->create(['name' => 'Mira']);
    $this->ute = User::factory()->writer()->create(['name' => 'Ute']);
    $this->lea = User::factory()->writer()->create(['name' => 'Lea']);
    $this->tom = User::factory()->writer()->create(['name' => 'Tom']);
    $this->ada = User::factory()->admin()->create(['name' => 'Ada']);
    $this->rea = User::factory()->reader()->create(['name' => 'Rea']);

    $this->actingAs($this->mira);
    $this->folder = app(Folders::class)->create(null, 'Tagebuch');
    $this->sub = app(Folders::class)->create($this->folder->id, '2026');
    $this->sibling = app(Folders::class)->create($this->folder->id, '2027');
    $this->open = app(Folders::class)->create(null, 'Familie');
    $this->note = app(Notes::class)->create($this->sub->id, 'Geheim', "Nur für uns\n\n- [ ] Aufgabe >2026-11-12", ['privat']);
    $this->openNote = app(Notes::class)->create($this->open->id, 'Einkauf', 'Milch');
    app(FolderSharing::class)->update($this->mira, $this->folder, FolderAudience::Restricted, [
        $this->ute->id => false,
        $this->lea->id => true,
        $this->rea->id => true,
    ]);
    NoteVersion::forceCreate(['note_id' => $this->note->id, 'title' => 'Alt', 'markdown' => 'Früher', 'saved_at' => now(), 'reason' => 'auto']);
    $this->assertRefused = function (callable $attempt): void {
        $before = everything();
        expect($attempt)->toThrow(AccessDenied::class);
        app(FolderAccess::class)->forget();
        expect(everything())->toBe($before);
    };
    $this->assertUntouched = function (callable $attempt): void {
        $before = everything();
        $attempt();
        app(FolderAccess::class)->forget();
        expect(everything())->toBe($before);
    };
});

/*
 * The services: where every change happens.
 */

it('refuses every change to a note to whoever may not write', function (string $who, Closure $change): void {
    $this->actingAs($this->{$who});
    $note = theNote($this->note->id);

    ($this->assertRefused)(fn () => $change(app(Notes::class), $note));
})->with(['ute', 'tom', 'ada', 'rea'])->with('changes to a note');

it('allows every change to a note to whoever may write', function (string $who, Closure $change): void {
    $this->actingAs($this->{$who});
    $before = everything();

    $change(app(Notes::class), theNote($this->note->id));

    expect(everything())->not->toBe($before);
})->with(['mira', 'lea'])->with('changes to a note');

it('refuses every change to a folder to whoever may not write', function (string $who, Closure $change): void {
    $this->actingAs($this->{$who});
    $folder = theFolder($this->sub->id);

    ($this->assertRefused)(fn () => $change(app(Folders::class), $folder));
})->with(['ute', 'rea'])->with('changes to a folder');

it('refuses every change to a folder to someone who cannot see it', function (string $who, Closure $change): void {
    $this->actingAs($this->{$who});
    $folder = theFolder($this->sub->id);
    $before = DB::table('folders')->where('id', $this->sub->id)->first();

    // A new subfolder has no parent then: it lands at the top level, in nothing of Mira's.
    try {
        $change(app(Folders::class), $folder);
    } catch (AccessDenied) {
    }

    expect(DB::table('folders')->where('id', $this->sub->id)->first())->toEqual($before)
        ->and(DB::table('folders')->where('parent_id', $this->sub->id)->exists())->toBeFalse();
})->with(['tom', 'ada'])->with('changes to a folder');

it('allows every change to a folder to whoever may write', function (string $who, Closure $change): void {
    $this->actingAs($this->{$who});
    $before = everything();

    $change(app(Folders::class), theFolder($this->sub->id));

    expect(everything())->not->toBe($before);
})->with(['mira', 'lea'])->with('changes to a folder');

it('brings something back from the trash only for whoever may write', function (): void {
    app(Notes::class)->trash(theNote($this->note->id));
    app(Folders::class)->trash(theFolder($this->sibling->id));

    $this->actingAs($this->ute);
    ($this->assertRefused)(fn () => app(Notes::class)->restore(theNote($this->note->id)));
    ($this->assertRefused)(fn () => app(Folders::class)->restore(theFolder($this->sibling->id)));
    $this->actingAs($this->rea);
    ($this->assertRefused)(fn () => app(Notes::class)->restore(theNote($this->note->id)));

    $this->actingAs($this->lea);
    app(Notes::class)->restore(theNote($this->note->id));
    app(Folders::class)->restore(theFolder($this->sibling->id));
    expect(theNote($this->note->id)->trashed())->toBeFalse()
        ->and(theFolder($this->sibling->id)->trashed())->toBeFalse();
});

it('creates in a folder only for whoever may write there', function (): void {
    $this->actingAs($this->ute);
    ($this->assertRefused)(fn () => app(Notes::class)->create($this->sub->id, 'Neu'));
    ($this->assertRefused)(fn () => app(Folders::class)->create($this->sub->id, 'Neu'));

    $this->actingAs($this->rea);
    ($this->assertRefused)(fn () => app(Notes::class)->create(null, 'Neu'));
    ($this->assertRefused)(fn () => app(Folders::class)->create(null, 'Neu'));

    // Tom does not even see the folder: what he creates stays out of it.
    $this->actingAs($this->tom);
    expect(app(Notes::class)->create($this->sub->id, 'Neu')->folder_id)->toBeNull()
        ->and(app(Folders::class)->create($this->sub->id, 'Neu')->parent_id)->toBeNull();

    $this->actingAs($this->lea);
    expect(app(Notes::class)->create($this->sub->id, 'Neu')->folder_id)->toBe($this->sub->id)
        ->and(app(Folders::class)->create($this->sub->id, 'Neu')->parent_id)->toBe($this->sub->id);
});

it('moves a note only with write access on both sides', function (): void {
    // Out of a folder that may only be read.
    $this->actingAs($this->ute);
    ($this->assertRefused)(fn () => app(Notes::class)->move(theNote($this->note->id), $this->open->id));
    ($this->assertRefused)(fn () => app(Notes::class)->move(theNote($this->note->id), null));
    // Into one.
    ($this->assertRefused)(fn () => app(Notes::class)->move(theNote($this->openNote->id), $this->sub->id));

    $this->actingAs($this->lea);
    app(Notes::class)->move(theNote($this->note->id), $this->sibling->id);
    expect(theNote($this->note->id)->folder_id)->toBe($this->sibling->id);
    app(Notes::class)->move(theNote($this->openNote->id), $this->sub->id);
    expect(theNote($this->openNote->id)->folder_id)->toBe($this->sub->id);
});

it('leaves it to the owner to show something to other people by moving it', function (): void {
    $owners = 'Nur wem der Ordner gehört, entscheidet, wer ihn sieht – an diesem Ort sähen ihn andere.';
    $before = everything();

    $this->actingAs($this->lea);
    expect(fn () => app(Notes::class)->move(theNote($this->note->id), $this->open->id))->toThrow(AccessDenied::class, $owners)
        ->and(fn () => app(Notes::class)->move(theNote($this->note->id), null))->toThrow(AccessDenied::class, $owners)
        ->and(fn () => app(Folders::class)->move(theFolder($this->sub->id), $this->open->id))->toThrow(AccessDenied::class, $owners)
        ->and(everything())->toBe($before);

    $this->actingAs($this->mira);
    app(Notes::class)->move(theNote($this->note->id), $this->open->id);
    expect(theNote($this->note->id)->folder_id)->toBe($this->open->id);
    expect(app(Folders::class)->move(theFolder($this->sub->id), $this->open->id))->toBeTrue();
});

it('moves a folder only with write access to it and to the new parent', function (): void {
    $this->actingAs($this->ute);
    ($this->assertRefused)(fn () => app(Folders::class)->move(theFolder($this->sub->id), $this->sibling->id));
    ($this->assertRefused)(fn () => app(Folders::class)->move(theFolder($this->sub->id), null));
    ($this->assertRefused)(fn () => app(Folders::class)->move(theFolder($this->open->id), $this->sub->id));

    $this->actingAs($this->lea);
    expect(app(Folders::class)->move(theFolder($this->sub->id), $this->sibling->id))->toBeTrue()
        ->and(theFolder($this->sub->id)->parent_id)->toBe($this->sibling->id);
});

it('lets everyone sort – even in a folder they may only read', function (): void {
    $this->actingAs($this->ute);

    expect(app(Folders::class)->move(theFolder($this->sibling->id), $this->folder->id, 0))->toBeTrue()
        ->and(theFolder($this->sibling->id)->position)->toBe(0)
        ->and(theFolder($this->sibling->id)->parent_id)->toBe($this->folder->id);
});

/*
 * The policies themselves.
 */

it('answers for the account asked about, not for whoever is signed in', function (): void {
    $note = theNote($this->note->id);
    $folder = theFolder($this->sub->id);
    $this->actingAs($this->tom);

    foreach (['update', 'delete', 'restore', 'forceDelete'] as $ability) {
        expect($this->mira->can($ability, $note))->toBeTrue()
            ->and($this->lea->can($ability, $note))->toBeTrue()
            ->and($this->ute->can($ability, $note))->toBeFalse()
            ->and($this->tom->can($ability, $note))->toBeFalse()
            ->and($this->ada->can($ability, $note))->toBeFalse()
            ->and($this->rea->can($ability, $note))->toBeFalse()
            ->and($this->lea->can($ability, $folder))->toBeTrue()
            ->and($this->ute->can($ability, $folder))->toBeFalse();
    }
    expect($this->lea->can('create', [Note::class, $this->sub->id]))->toBeTrue()
        ->and($this->ute->can('create', [Note::class, $this->sub->id]))->toBeFalse()
        ->and($this->ute->can('create', [Folder::class, $this->sub->id]))->toBeFalse()
        ->and($this->mira->can('move', [$note, $this->open->id]))->toBeTrue()
        ->and($this->lea->can('move', [$note, $this->open->id]))->toBeFalse()
        ->and($this->lea->can('move', [$note, $this->sibling->id]))->toBeTrue();
});

it('goes by the role alone while nothing on the instance is restricted', function (): void {
    FolderAccess::unrestricted(fn () => app(FolderSharing::class)->update($this->mira, theFolder($this->folder->id), FolderAudience::Everyone));
    app(FolderAccess::class)->forget();
    $note = theNote($this->note->id);

    expect($this->ute->can('update', $note))->toBeTrue()
        ->and($this->tom->can('create', [Folder::class, null]))->toBeTrue()
        ->and($this->ada->can('forceDelete', $note))->toBeTrue()
        ->and($this->rea->can('update', $note))->toBeFalse()
        ->and($this->rea->can('create', [Note::class, null]))->toBeFalse();
});

it('asks nothing of console and queue, and of housekeeping that runs for everyone', function (): void {
    auth()->logout();
    app(Notes::class)->updateContent(theNote($this->note->id), title: 'Von der Konsole');
    expect(theNote($this->note->id)->title)->toBe('Von der Konsole');

    $this->actingAs($this->tom);
    FolderAccess::unrestricted(fn () => app(Notes::class)->updateContent(theNote($this->note->id), title: 'Hausmeister'));
    expect(theNote($this->note->id)->title)->toBe('Hausmeister');
    ($this->assertRefused)(fn () => app(Notes::class)->updateContent(theNote($this->note->id), title: 'Wieder Tom'));
});

it('finds the policies by the models', function (): void {
    expect(Gate::getPolicyFor(Note::class))->toBeInstanceOf(NotePolicy::class)
        ->and(Gate::getPolicyFor(Folder::class))->toBeInstanceOf(FolderPolicy::class);
});

it('still renames a label no note carries yet', function (): void {
    app(Labels::class)->create('leer');

    expect(app(Labels::class)->rename('leer', 'voll'))->toBe('voll')
        ->and(DB::table('labels')->where('name', 'voll')->exists())->toBeTrue()
        ->and(DB::table('labels')->where('name', 'leer')->exists())->toBeFalse();
});

it('duplicates what can be seen, and only where one may write', function (): void {
    $this->actingAs($this->lea);
    expect(app(Notes::class)->duplicate(theNote($this->note->id))->folder_id)->toBe($this->sub->id);

    $this->actingAs($this->tom);
    ($this->assertRefused)(fn () => app(Notes::class)->duplicate(theNote($this->note->id)));
    expect($this->tom->can('view', theNote($this->note->id)))->toBeFalse()
        ->and($this->ute->can('view', theNote($this->note->id)))->toBeTrue();
});

it('makes nobody fail for changing nothing', function (): void {
    $this->actingAs($this->ute);
    $note = theNote($this->note->id);

    ($this->assertUntouched)(function () use ($note): void {
        app(Notes::class)->updateContent($note, markdown: $note->markdown, title: $note->title);
        app(Notes::class)->saveFromEditor($note, $note->markdown, $note->revision);
        app(Notes::class)->setDate($note, $note->date);
    });
});

/*
 * The guard: nothing new slips past. Every public method of the two services
 * asks a policy, goes through one that does – or is listed here as reading.
 */

it('has every public method of Notes and Folders ask a policy', function (string $class, array $reading, array $through): void {
    $methods = (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC);
    $lines = file((string) (new ReflectionClass($class))->getFileName());

    foreach ($methods as $method) {
        $name = $method->getName();
        if ($name === '__construct' || in_array($name, $reading, true)) {
            continue;
        }
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $delegate = $through[$name] ?? null;

        expect($delegate !== null ? str_contains($body, '$this->'.$delegate.'(') : str_contains($body, '$this->authorize('))
            ->toBeTrue("$class::$name changes something without asking a policy");
    }
})->with([
    'notes' => [Notes::class, ['refreshLinks'], ['createPdf' => 'create', 'append' => 'updateContent']],
    'folders' => [Folders::class, ['colorFor', 'nextPosition'], ['findOrCreatePath' => 'create']],
]);

it('leaves write checks out of the observers – a policy is where one looks', function (): void {
    foreach (['NoteObserver', 'FolderObserver'] as $observer) {
        expect((string) file_get_contents(app_path("Observers/$observer.php")))->not->toContain('assert')->not->toContain('canWrite');
    }
});

/*
 * What people use: every way in ends at the same check.
 */

it('holds in the editor', function (string $who, string $method, array $arguments): void {
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(NoteEditor::class, ['note' => $this->note->id])->call($method, ...$arguments));
})->with(['ute', 'tom', 'ada'])->with([
    'text' => ['saveContent', ['Anders', 0]],
    'label added' => ['addTag', ['neu']],
    'label removed' => ['removeTag', ['privat']],
    'day' => ['setDate', ['2026-12-24']],
    'pin' => ['togglePin', []],
    'moved' => ['move', [null]],
    'trashed' => ['trash', []],
    'destroyed' => ['destroy', []],
    'history cleared' => ['clearVersions', []],
]);

it('keeps the title in the editor as it is', function (string $who): void {
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(NoteEditor::class, ['note' => $this->note->id])->set('title', 'Anders'));
})->with(['ute', 'tom']);

it('brings no version back in the editor', function (string $who): void {
    $this->actingAs($this->{$who});
    $version = NoteVersion::where('note_id', $this->note->id)->value('id');

    ($this->assertUntouched)(fn () => Livewire::test(NoteEditor::class, ['note' => $this->note->id])->call('restoreVersion', $version));
})->with(['ute', 'tom']);

it('holds in the note list', function (string $who, string $method, Closure $arguments): void {
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(NoteList::class, ['view' => 'all', 'note' => ''])->call($method, ...$arguments($this->note->id, $this->open->id)));
})->with(['ute', 'tom'])->with([
    'pin' => ['togglePin', fn (string $id, string $open) => [$id]],
    'moved' => ['move', fn (string $id, string $open) => [$id, $open]],
    'trashed' => ['trash', fn (string $id, string $open) => [$id]],
    'many moved' => ['bulk', fn (string $id, string $open) => ['move', [$id], $open]],
    'many labelled' => ['bulk', fn (string $id, string $open) => ['label', [$id], 'neu']],
    'many pinned' => ['bulk', fn (string $id, string $open) => ['pin', [$id], '1']],
    'many trashed' => ['bulk', fn (string $id, string $open) => ['trash', [$id]]],
    'task ticked off' => ['toggleTask', fn (string $id, string $open) => [$id, 2, 'Aufgabe >2026-11-12', true]],
]);

it('holds in the trash', function (string $who, string $method, bool $folder): void {
    app(Notes::class)->trash(theNote($this->note->id));
    app(Folders::class)->trash(theFolder($this->sibling->id));
    $this->actingAs($this->{$who});
    $id = $folder ? $this->sibling->id : $this->note->id;

    ($this->assertUntouched)(fn () => Livewire::test(NoteList::class, ['view' => 'trash', 'note' => ''])->call($method, $id));
})->with(['ute', 'tom'])->with([
    'note back' => ['restore', false],
    'note gone' => ['destroy', false],
    'folder back' => ['restoreFolder', true],
    'folder gone' => ['destroyFolder', true],
]);

it('empties only what may be emptied', function (string $who): void {
    app(Notes::class)->trash(theNote($this->note->id));
    app(Folders::class)->trash(theFolder($this->sibling->id));
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(NoteList::class, ['view' => 'trash', 'note' => ''])->call('emptyTrash'));
})->with(['ute', 'tom']);

it('holds in the sidebar', function (string $who, string $method, Closure $arguments): void {
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(Sidebar::class, ['view' => 'all'])->call($method, ...$arguments($this->sub->id, $this->sibling->id)));
})->with(['ute', 'tom'])->with([
    'renamed' => ['rename', fn (string $id, string $other) => [$id, 'Anders']],
    'colour' => ['setColor', fn (string $id, string $other) => [$id, 'red']],
    'icon' => ['setIcon', fn (string $id, string $other) => [$id, 'pin']],
    'moved' => ['moveFolder', fn (string $id, string $other) => [$id, $other]],
    'to the top' => ['moveFolder', fn (string $id, string $other) => [$id, null]],
    'trashed' => ['trashFolder', fn (string $id, string $other) => [$id]],
    'label renamed' => ['renameLabel', fn (string $id, string $other) => ['privat', 'oeffentlich']],
    'label deleted' => ['deleteLabel', fn (string $id, string $other) => ['privat']],
]);

it('adds no subfolder from the sidebar to a folder that may only be read', function (): void {
    $this->actingAs($this->ute);

    ($this->assertUntouched)(fn () => Livewire::test(Sidebar::class, ['view' => 'all'])->call('addFolder', $this->sub->id));
});

it('holds for what is dragged and dropped', function (string $who, string $kind, Closure $id, Closure $zone): void {
    $this->actingAs($this->{$who});

    ($this->assertUntouched)(fn () => Livewire::test(Workspace::class)->call('drop', $kind, $id($this), $zone($this)));
})->with(['ute', 'tom'])->with([
    'note to the trash' => ['note', fn ($t) => $t->note->id, fn ($t) => 'trash'],
    'note to the top' => ['note', fn ($t) => $t->note->id, fn ($t) => 'root-notes'],
    'note into a folder' => ['note', fn ($t) => $t->note->id, fn ($t) => 'folder:'.$t->open->id],
    'folder to the trash' => ['folder', fn ($t) => $t->sub->id, fn ($t) => 'trash'],
    'folder to the top' => ['folder', fn ($t) => $t->sub->id, fn ($t) => 'root-folders'],
]);

it('tells people why instead of showing an error', function (): void {
    $this->actingAs($this->ute);

    Livewire::test(NoteEditor::class, ['note' => $this->note->id])->call('clearVersions')
        ->assertDispatched('access-denied', message: 'Dafür fehlen dir in diesem Ordner die Rechte – du darfst ihn nur lesen.');
});

it('changes a selection all at once or not at all', function (): void {
    $this->actingAs($this->lea);
    $mine = app(Notes::class)->create($this->open->id, 'Meine');
    $this->actingAs($this->ute);

    ($this->assertRefused)(fn () => app(NoteBatch::class)->apply(BulkAction::Pin, [$mine->id, $this->note->id], '1'));
    ($this->assertRefused)(fn () => app(NoteBatch::class)->apply(BulkAction::Move, [$mine->id], $this->sub->id));
});

it('takes labels only off notes that may be changed', function (): void {
    $this->actingAs($this->ute);

    ($this->assertUntouched)(function (): void {
        app(Labels::class)->delete('privat');
        app(Labels::class)->rename('privat', 'anders');
    });
});

it('lets no annotation through for whoever may only read', function (): void {
    $body = ['strokes' => [['points' => [0.1, 0.2, 0.5]]], 'comments' => []];

    $this->actingAs($this->ute);
    $this->postJson(route('annotations.save', [$this->note->id, 1]), $body)->assertForbidden();
    $this->actingAs($this->tom);
    $this->postJson(route('annotations.save', [$this->note->id, 1]), $body)->assertNotFound();
    expect(Annotation::count())->toBe(0);

    $this->actingAs($this->lea);
    $this->postJson(route('annotations.save', [$this->note->id, 1]), $body)->assertOk();
    expect(Annotation::count())->toBe(1);
});

it('adds no note about a PDF where nobody may write', function (): void {
    $this->actingAs($this->ute);
    $note = theNote($this->note->id);
    $this->actingAs($this->mira);
    $other = app(Notes::class)->create($this->sub->id, 'Dazu');
    $this->actingAs($this->ute);

    ($this->assertRefused)(fn () => app(PdfNotes::class)->remark($note, 'Gedanke'));
    ($this->assertRefused)(fn () => app(PdfNotes::class)->newNote($note));
    ($this->assertRefused)(fn () => app(PdfNotes::class)->link($note, $other));
});

it('makes nothing from a template where nobody may write', function (): void {
    $single = Template::create(['name' => 'Eine', 'title' => 'Neu', 'markdown' => 'Text']);
    $structure = Template::create(['name' => 'Viele', 'structure' => ['folders' => [['path' => [], 'icon' => '']], 'notes' => [['key' => 'a', 'path' => [], 'title' => 'Neu', 'markdown' => 'Text', 'tags' => []]]]]);
    $this->actingAs($this->ute);

    ($this->assertRefused)(fn () => app(Templates::class)->use($single, $this->sub->id));
    ($this->assertRefused)(fn () => app(Templates::class)->use($structure, $this->sub->id));
});

it('keeps what a device wrote offline in the history, and the note as it is', function (): void {
    $this->actingAs($this->ute);
    $note = theNote($this->note->id);

    $results = $this->postJson(route('offline.sync'), ['changes' => [
        ['id' => $note->id, 'base' => $note->revision, 'title' => 'Unterwegs', 'markdown' => 'Unterwegs ergänzt', 'tags' => ['offline'], 'folderId' => $this->sub->id, 'created' => false],
    ]])->assertOk()->json('results');

    expect($results[0]['status'])->toBe('conflict')
        ->and(theNote($note->id)->markdown)->toBe($note->markdown)
        ->and(theNote($note->id)->tags())->toBe(['privat']);
});

it('holds for the assistant', function (string $who, string $tool, Closure $arguments): void {
    $this->actingAs($this->{$who});
    $call = function () use ($tool, $arguments): void {
        $proposal = app(ToolRegistry::class)->evaluate($tool, (string) json_encode($arguments($this)), true);
        if ($proposal instanceof Proposal) {
            try {
                ($proposal->run)();
            } catch (AccessDenied) {
            }
        }
    };

    ($this->assertUntouched)($call);
})->with(['ute', 'tom'])->with([
    'note changed' => ['updateNote', fn ($t) => ['noteId' => $t->note->id, 'markdown' => 'Anders']],
    'note labelled' => ['updateNote', fn ($t) => ['noteId' => $t->note->id, 'labels' => ['neu']]],
    'note dated' => ['updateNote', fn ($t) => ['noteId' => $t->note->id, 'date' => '2026-12-24']],
    'appended' => ['appendToNote', fn ($t) => ['noteId' => $t->note->id, 'markdown' => 'Dazu']],
    'note moved' => ['moveNote', fn ($t) => ['noteId' => $t->note->id, 'folderId' => $t->open->id]],
    'note trashed' => ['trashNote', fn ($t) => ['noteId' => $t->note->id]],
    'folder renamed' => ['renameFolder', fn ($t) => ['folderId' => $t->sub->id, 'name' => 'Anders']],
    'folder moved' => ['moveFolder', fn ($t) => ['folderId' => $t->sub->id, 'parentId' => $t->sibling->id]],
    'folder trashed' => ['trashFolder', fn ($t) => ['folderId' => $t->sub->id]],
]);

it('holds for what the assistant creates in a folder that may only be read', function (string $tool, Closure $arguments): void {
    $this->actingAs($this->ute);

    ($this->assertRefused)(function () use ($tool, $arguments): void {
        $proposal = app(ToolRegistry::class)->evaluate($tool, (string) json_encode($arguments($this)), true);
        expect($proposal)->toBeInstanceOf(Proposal::class);
        ($proposal->run)();
    });
})->with([
    'note' => ['createNote', fn ($t) => ['title' => 'Neu', 'folderId' => $t->sub->id]],
    'folder' => ['createFolder', fn ($t) => ['name' => 'Neu', 'parentId' => $t->sub->id]],
]);

it('holds for an AI app over MCP, and says what went wrong', function (): void {
    app(InstanceSettings::class)->setMcpEnabled(true);
    [, $key] = app(AccessTokens::class)->issue($this->ute, 'Claude', true);
    auth()->logout();
    $before = everything();

    $answer = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'updateNote', 'arguments' => ['noteId' => $this->note->id, 'markdown' => 'Anders']]], ['Authorization' => 'Bearer '.$key])->assertOk();

    expect($answer->json('result.isError'))->toBeTrue()
        ->and($answer->json('result.content.0.text'))->toContain('du darfst ihn nur lesen')
        ->and(Note::withoutGlobalScopes()->whereKey($this->note->id)->value('markdown'))->not->toBe('Anders');
    app(FolderAccess::class)->forget();
    expect(json_decode(everything(), true)['notes'])->toEqual(json_decode($before, true)['notes']);
});

it('keeps the version history from whoever may only read, or not see the note at all', function (string $who): void {
    $this->actingAs($this->{$who});

    Livewire::test(NoteEditor::class, ['note' => $this->note->id])->call('clearVersions');

    expect(NoteVersion::where('note_id', $this->note->id)->count())->toBe(1);
})->with(['ute', 'tom']);

it('clears the history for whoever may write', function (): void {
    $this->actingAs($this->lea);

    Livewire::test(NoteEditor::class, ['note' => $this->note->id])->call('clearVersions');

    expect(NoteVersion::where('note_id', $this->note->id)->count())->toBe(0);
});

it('leaves no trace in the history of a change that was not allowed', function (): void {
    $this->actingAs($this->ute);
    $note = theNote($this->note->id);

    expect(fn () => app(Notes::class)->updateContent($note, markdown: str_repeat('Ganz anders. ', 50)))->toThrow(AccessDenied::class)
        ->and(fn () => app(Notes::class)->saveFromEditor($note, 'Anders', 1 + $note->revision))->toThrow(AccessDenied::class)
        ->and(NoteVersion::where('note_id', $this->note->id)->count())->toBe(1);
});

it('keeps roles apart from folders: a reader stays a reader wherever invited to write', function (): void {
    expect($this->rea->role)->toBe(Role::Reader);
    $this->actingAs($this->rea);

    ($this->assertRefused)(fn () => app(Notes::class)->updateContent(theNote($this->note->id), title: 'Anders'));
});
