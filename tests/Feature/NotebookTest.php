<?php

declare(strict_types=1);

use App\Enums\TrashPeriod;
use App\Enums\VersionReason;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Sidebar;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Mention;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\User;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Labels;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->signIn();
});

it('takes the whole subtree into the trash with a folder and brings it back', function (): void {
    $root = app(Folders::class)->create(null, 'Arbeit');
    $child = app(Folders::class)->create($root->id, 'Projekte');
    $note = app(Notes::class)->create($child->id, 'Plan');
    $older = app(Notes::class)->create($child->id, 'Alt');
    // Trashed before: it stays in the trash when the folder comes back.
    app(Notes::class)->trash($older);

    app(Folders::class)->trash($root);
    expect(Folder::count())->toBe(0)
        ->and(Note::onlyTrashed()->find($note->id)?->trashed_with_folder)->toBe($root->id);

    app(Folders::class)->restore(Folder::onlyTrashed()->findOrFail($root->id));
    expect(Folder::count())->toBe(2)
        ->and(Note::whereKey($note->id)->exists())->toBeTrue()
        ->and(Note::onlyTrashed()->whereKey($older->id)->exists())->toBeTrue();
});

it('shows in the trash how many notes went with each folder', function (): void {
    $work = app(Folders::class)->create(null, 'Arbeit');
    $home = app(Folders::class)->create(null, 'Zuhause');
    app(Notes::class)->create(app(Folders::class)->create($work->id, 'Projekte')->id, 'Plan');
    app(Notes::class)->create($work->id, 'Liste');
    app(Folders::class)->trash($work);
    app(Folders::class)->trash($home);

    Livewire::test(NoteList::class, ['view' => 'trash'])
        ->assertSee('Arbeit')->assertSee('2 Notizen')
        ->assertSee('Zuhause')->assertDontSee('1 Notiz');
});

it('never moves a folder into its own descendants', function (): void {
    $a = app(Folders::class)->create(null, 'A');
    $b = app(Folders::class)->create($a->id, 'B');
    $c = app(Folders::class)->create($b->id, 'C');

    expect(app(Folders::class)->move($a, $c->id))->toBeFalse()
        ->and(app(Folders::class)->move($a, $a->id))->toBeFalse()
        ->and(app(Folders::class)->move($c, null, 0))->toBeTrue()
        ->and($c->fresh())->parent_id->toBeNull()->position->toBe(0)
        ->and($a->fresh()->position)->toBe(1);
});

it('passes the colour on to subfolders and gives new top-level folders another one', function (): void {
    $a = app(Folders::class)->create(null, 'A');
    $b = app(Folders::class)->create($a->id, 'B');
    app(Folders::class)->setColor($a, 'green');
    expect($b->fresh()->color)->toBe('green');

    $other = app(Folders::class)->create(null, 'Andere');
    expect($other->color)->not->toBe($a->fresh()->color);
});

it('renames and deletes labels', function (): void {
    $note = app(Notes::class)->create(null, 'Einkauf', '', ['Haushalt', '#Wichtig']);
    expect($note->tags())->toBe(['haushalt', 'wichtig']);

    app(Labels::class)->rename('haushalt', 'Zuhause Sachen');
    expect($note->fresh()->tags())->toBe(['wichtig', 'zuhause-sachen'])
        ->and(Label::whereKey('haushalt')->exists())->toBeFalse();

    app(Labels::class)->delete('wichtig');
    expect($note->fresh()->tags())->toBe(['zuhause-sachen'])
        ->and(Note::whereKey($note->id)->exists())->toBeTrue();
});

it('searches titles, content and labels but not the trash', function (): void {
    $a = app(Notes::class)->create(null, 'Miete (alt)', 'Die **Möhre** ist orange.');
    $b = app(Notes::class)->create(null, 'Anderes', 'nichts', ['steuer']);
    $c = app(Notes::class)->create(null, 'Weg', 'Möhre im Papierkorb');
    app(Notes::class)->trash($c);
    $search = app(Search::class);

    expect($search->matchingIds('Miete (alt'))->toBe([$a->id])
        ->and($search->matchingIds('mohre'))->toBe([$a->id])
        ->and($search->matchingIds('steu'))->toBe([$b->id])
        ->and($search->matchingIds('   '))->toBeNull();
});

it('keeps versions after a quiet period or a large change', function (): void {
    $this->freezeTime();
    $notes = app(Notes::class);
    $note = $notes->create(null, 'Tagebuch', 'Erster Stand mit etwas Text darin.');
    // The very first content of an empty note is nothing to go back to.
    expect(NoteVersion::count())->toBe(0);

    // The first change keeps the state before it …
    $notes->updateContent($note, markdown: 'Erster Stand mit etwas Text darin!');
    expect(NoteVersion::count())->toBe(1);

    // … a small change right after it does not …
    $notes->updateContent($note, markdown: 'Erster Stand mit etwas Text darin?');
    expect(NoteVersion::count())->toBe(1);

    // … after the quiet period it does again …
    $this->travel((int) config('notes.versions.quiet_seconds') + 60)->seconds();
    $notes->updateContent($note, markdown: 'Erster Stand mit etwas Text darin.');
    expect(NoteVersion::count())->toBe(2);

    // … and a large change always does.
    $notes->updateContent($note, markdown: 'Ganz anders.');
    expect(NoteVersion::count())->toBe(3);

    // Restoring turns the current state into a version itself.
    $notes->restoreVersion($note->fresh(), NoteVersion::where('note_id', $note->id)->orderBy('id')->firstOrFail());
    expect($note->fresh()->markdown)->toBe('Erster Stand mit etwas Text darin.')
        ->and(NoteVersion::count())->toBe(4);
});

it('empties the trash after the shared period', function (): void {
    $this->freezeTime();
    app(InstanceSettings::class)->setTrashPeriod(TrashPeriod::Week);
    $note = app(Notes::class)->create(null, 'Alt');
    app(Notes::class)->trash($note);
    expect(app(Housekeeping::class)->purgeOldTrash())->toBe(0);

    $this->travel(8)->days();
    expect(app(Housekeeping::class)->purgeOldTrash())->toBe(1)
        ->and(Note::withTrashed()->whereKey($note->id)->exists())->toBeFalse();
});

it('shows the current title in links and reports missing targets', function (): void {
    $target = app(Notes::class)->create(null, 'Neuer Titel');

    $result = app(Notes::class)->refreshLinks('Siehe [['.$target->id.'|Alter Titel]] und [[nt_weg|Verschwunden]].');

    expect($result['markdown'])->toContain('[['.$target->id.'|Neuer Titel]]')
        ->and($result['missing'])->toBe(['nt_weg']);
});

it('lets the latest editor win a save conflict and keeps the overwritten text in the history', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Stand vom Laptop');
    $staleBase = $note->revision;
    app(Notes::class)->updateContent($note, markdown: 'Stand vom Telefon');

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('saveContent', 'Stand vom Laptop, weitergeschrieben', $staleBase)
        ->assertReturned(fn (array $result): bool => $result['conflict'] === true);

    expect($note->fresh()->markdown)->toBe('Stand vom Laptop, weitergeschrieben')
        ->and(NoteVersion::where('note_id', $note->id)->where('reason', VersionReason::Conflict)->value('markdown'))->toBe('Stand vom Telefon');
});

it('saves a late save into the note it was written in, not the one open by now', function (): void {
    $first = app(Notes::class)->create(null, 'Erste', 'eins');
    $second = app(Notes::class)->create(null, 'Zweite', 'zwei');

    // The column has already switched to the second note when the first editor's last save arrives.
    Livewire::test(NoteEditor::class, ['note' => $second->id])
        ->call('saveContent', 'eins, weiter', $first->revision, $first->id);

    expect($first->fresh()->markdown)->toBe('eins, weiter')
        ->and($second->fresh()->markdown)->toBe('zwei');
});

it('reports no conflict when the stale save changes nothing', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'eins');
    $staleBase = $note->revision;
    app(Notes::class)->updateContent($note, markdown: 'zwei');

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('saveContent', 'zwei', $staleBase)
        ->assertReturned(fn (array $result): bool => $result['conflict'] === false);

    expect(NoteVersion::where('reason', VersionReason::Conflict)->exists())->toBeFalse();
});

it('tells the open editor about the revision a new title or label brings, so its next save is no conflict', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $before = $note->revision;
    $editor = Livewire::test(NoteEditor::class, ['note' => $note->id]);

    $step = fn (int $from): Closure => fn (string $event, array $params): bool => $params === ['id' => $note->id, 'previous' => $from, 'revision' => $from + 1];

    $editor->call('addTag', 'Neu')->assertDispatched('note-revision', $step($before));
    $editor->set('title', 'Plan 2')->assertDispatched('note-revision', $step($before + 1));

    $editor->call('saveContent', 'Text, weiter', $before + 2)
        ->assertReturned(fn (array $result): bool => $result['conflict'] === false);
    expect(NoteVersion::where('reason', VersionReason::Conflict)->exists())->toBeFalse();
});

it('takes back a call when the mention becomes someone else – only the caller’s own', function (): void {
    $uwe = User::factory()->create();
    $lea = User::factory()->create();
    $note = app(Notes::class)->create(null, 'Plan', 'Bitte prüfen');
    // Someone else called Uwe into the same note – that stays.
    app(Mentions::class)->call($note, $lea->id, $uwe->id);

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->call('mention', $uwe->id)->assertReturned(true)
        ->call('withdrawMention', $uwe->id)->assertDispatched('inbox-changed')
        ->call('mention', $lea->id)->assertReturned(true);

    expect(Mention::where('to_user_id', $uwe->id)->pluck('from_user_id')->all())->toBe([$lea->id])
        ->and(Mention::where('to_user_id', $lea->id)->where('from_user_id', $this->user->id)->exists())->toBeTrue();
});

it('reminds oneself – the note lands in one’s own inbox, which then shows up when alone on the instance', function (): void {
    $note = app(Notes::class)->create(null, 'Steuer', 'Belege sammeln');
    Livewire::test(Sidebar::class, ['view' => 'all'])->assertDontSee('Posteingang');

    Livewire::test(NoteEditor::class, ['note' => $note->id])
        ->assertSee('&quot;self&quot;:true', false)
        ->call('mention', $this->user->id)->assertReturned(true);

    Livewire::test(Sidebar::class, ['view' => 'all'])->assertSee('Posteingang');
    Livewire::test(NoteList::class, ['view' => 'inbox', 'note' => ''])->assertSee('Du selbst')->assertSee('Steuer');
});
