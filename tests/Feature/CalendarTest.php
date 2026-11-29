<?php

declare(strict_types=1);

use App\Enums\FolderAudience;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\Workspace;
use App\Models\Note;
use App\Models\Template;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\ToolRegistry;
use App\Services\Backup\BackupExport;
use App\Services\Backup\LegacyImport;
use App\Services\Notes\Calendar;
use App\Services\Notes\Folders;
use App\Services\Notes\MarkdownImport;
use App\Services\Notes\Notes;
use App\Support\Day;
use App\Support\Selection;
use App\Support\Text\DatedTasks;
use Livewire\Livewire;

/*
 * The calendar: a note belongs to a day, a task gets one in its text
 * (`>2026-11-12`). The month shows dots, the day what belongs to it – and
 * the day travels along in backups, exports, imports and MCP.
 */

beforeEach(function (): void {
    $this->signIn();
    $this->travelTo(now()->setDate(2026, 11, 4)->setTime(9, 0));
});

it('reads tasks with a day – not in code, not after an arrow, not on days that do not exist', function (): void {
    $markdown = implode("\n", [
        '- [ ] Angebot schicken >2026-11-12',
        '* [x] Erledigt **fett** >2026-11-12 nachmittags',
        '1. [ ] Nummeriert >2026-11-13',
        '- [ ] Ohne Tag',
        '- Kein Kästchen >2026-11-12',
        '- [ ] Pfeil => 2026-11-12 und a=>2026-11-12',
        '- [ ] Gibt es nicht >2026-02-30',
        '```',
        '- [ ] Beispiel >2026-11-12',
        '```',
    ]);

    expect(DatedTasks::in($markdown))->toBe([
        ['line' => 0, 'day' => '2026-11-12', 'done' => false, 'text' => 'Angebot schicken'],
        ['line' => 1, 'day' => '2026-11-12', 'done' => true, 'text' => 'Erledigt **fett** nachmittags'],
        ['line' => 2, 'day' => '2026-11-13', 'done' => false, 'text' => 'Nummeriert'],
    ]);
});

it('ticks a task only while its line still is that task', function (): void {
    $markdown = "Text\r\n- [ ] Angebot >2026-11-12\r\n- [ ] Rest";

    expect(DatedTasks::toggle($markdown, 1, 'Angebot', true))->toBe("Text\r\n- [x] Angebot >2026-11-12\r\n- [ ] Rest")
        ->and(DatedTasks::toggle($markdown, 1, 'Etwas anderes', true))->toBeNull()
        ->and(DatedTasks::toggle($markdown, 7, 'Angebot', true))->toBeNull();
});

it('shows whole weeks of a month with what each day holds – starting Monday or Sunday', function (): void {
    $notes = app(Notes::class);
    $notes->create(null, 'Zahnarzt', '', date: '2026-11-12');
    $notes->create(null, 'Projekt', "- [ ] Angebot >2026-11-12\n- [x] Anruf >2026-11-12\n- [x] Fertig >2026-11-30");
    $notes->create(null, 'Im Papierkorb', '', date: '2026-11-12')->delete();

    $weeks = app(Calendar::class)->weeks('2026-11');
    $days = collect($weeks)->flatten(1)->keyBy('day');
    expect($weeks)->toHaveCount(6)
        ->and($weeks[0][0]['day'])->toBe('2026-10-26')
        ->and($days['2026-11-12'])->toMatchArray(['notes' => 1, 'tasks' => 2, 'open' => 1, 'inMonth' => true])
        ->and($days['2026-11-30'])->toMatchArray(['tasks' => 1, 'open' => 0])
        ->and($days['2026-11-04']['today'])->toBeTrue()
        ->and($days['2026-10-26']['inMonth'])->toBeFalse()
        ->and(app(Calendar::class)->weeks('2026-11', sundayFirst: true)[0][0]['day'])->toBe('2026-11-01');
});

it('shows the chosen day – overdue tasks under today – and ticks tasks off there', function (): void {
    $notes = app(Notes::class);
    $notes->create(null, 'Zahnarzt', 'Um 10', date: '2026-11-04');
    $project = $notes->create(null, 'Projekt', "- [ ] Angebot schicken >2026-11-04\n- [ ] Rechnung >2026-11-01\n- [ ] Später >2026-11-20");

    $list = Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->assertSee('Mittwoch, 4. November 2026')
        ->assertSee('Zahnarzt')
        ->assertSee('Angebot schicken')
        ->assertSee('Überfällig')
        ->assertSee('Rechnung')
        ->assertDontSee('Später');

    $list->call('toggleTask', $project->id, 0, 'Angebot schicken', true)->assertDispatched('note-changed', id: $project->id);
    expect($project->refresh()->markdown)->toStartWith('- [x] Angebot schicken >2026-11-04')
        ->and($project->revision)->toBe(2);

    // The text moved on in the meantime – nothing happens.
    $list->call('toggleTask', $project->id, 1, 'Angebot schicken', true);
    expect($project->refresh()->markdown)->toContain('- [ ] Rechnung');

    // Another day shows no overdue tasks.
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-20', 'note' => ''])
        ->assertSee('Später')->assertDontSee('Überfällig')->assertDontSee('Rechnung');
});

it('leafs through months and finds its way back to today', function (): void {
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->assertSee('November 2026')
        ->call('leaf', 1)->assertSee('Dezember 2026')
        ->call('leaf', 1)->assertSee('Januar 2027')
        ->call('leaf', -5)->assertSee('Dezember 2026')
        ->set('shown', 'unsinn')->assertSee('November 2026')
        ->call('showToday')->assertSet('shown', '')->assertDispatched('select-view', view: 'calendar:2026-11-04');
});

it('shows a week with all its days – counted by its Monday, also when it starts on Sunday', function (): void {
    Note::factory()->create(['title' => 'Elternabend', 'date' => '2026-11-06']);
    Note::factory()->create(['title' => 'Steuer', 'markdown' => '- [ ] Belege sammeln >2026-11-08']);
    Note::factory()->create(['title' => 'Laternenumzug', 'date' => '2026-11-10']);

    $list = Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->call('showCalendar', 'week')
        ->assertSee('KW 45')->assertSee('Montag, 2. November')->assertSee('Sonntag, 8. November')
        ->assertSee('Elternabend')->assertSee('Belege sammeln')->assertDontSee('Laternenumzug');
    $list->call('leaf', 1)->assertSee('KW 46')->assertSee('Laternenumzug')->assertDontSee('Elternabend');

    $this->user->forceFill(['preferences' => ['weekStart' => 'sunday']])->save();
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->call('showCalendar', 'week')
        ->assertSee('KW 45')->assertSee('Sonntag, 1. November')->assertSee('Samstag, 7. November')->assertDontSee('Belege sammeln');
});

it('shows the agenda – only the days that have something, from the chosen day on', function (): void {
    Note::factory()->create(['title' => 'Zahnarzt', 'date' => '2026-11-20']);
    Note::factory()->create(['title' => 'Viel später', 'date' => '2027-01-15']);
    Note::factory()->create(['title' => 'Alt', 'markdown' => '- [ ] Liegen geblieben >2026-10-01']);

    $list = Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->call('showCalendar', 'agenda')
        ->assertSee('Freitag, 20. November')->assertSee('Zahnarzt')
        ->assertSee('Überfällig')->assertSee('Liegen geblieben')
        ->assertDontSee('Samstag, 21. November')->assertDontSee('Viel später');
    $list->call('leaf', 1)->call('leaf', 1)->assertSee('Viel später')->assertDontSee('Überfällig');

    // A day's name opens it on its own.
    $list->call('showDay', '2026-11-20')->assertSet('calendarView', 'day')->assertDispatched('select-view', view: 'calendar:2026-11-20');
});

it('leafs through days in the day view by choosing the next day', function (): void {
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->call('showCalendar', 'day')->assertSee('Mittwoch, 4. November 2026')->assertDontSee('calendar__grid', false)
        ->call('leaf', 1)->assertDispatched('select-view', view: 'calendar:2026-11-05')
        ->call('showCalendar', 'unsinn')->assertSet('calendarView', 'month');
});

it('treats a day without a value or a wrong one as today', function (): void {
    expect(Selection::parse('calendar')->key())->toBe('calendar:2026-11-04')
        ->and(Selection::parse('calendar:2026-13-01')->key())->toBe('calendar:2026-11-04')
        ->and(Selection::parse('calendar:2026-11-20')->day())->toBe('2026-11-20');
});

it('creates the daily note – blank with the day as title, or from the chosen template for that day', function (): void {
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-12', 'note' => ''])->call('createDailyNote', '2026-11-12');
    expect(Note::where('date', '2026-11-12')->sole()->title)->toBe('Donnerstag, 12. November 2026');

    $template = Template::create(['name' => 'Tagebuch', 'title' => 'Tagebuch {{datum}}', 'markdown' => 'KW {{kw}}', 'folder' => 'Journal/{{jahr}}']);
    $this->user->forceFill(['preferences' => ['dailyTemplate' => $template->id]])->save();
    Livewire::test(NoteList::class, ['view' => 'calendar:2027-01-05', 'note' => ''])->call('createDailyNote', '2027-01-05');

    $note = Note::where('date', '2027-01-05')->sole();
    expect($note->title)->toBe('Tagebuch 5. Januar 2027')
        ->and($note->markdown)->toBe('KW 1')
        ->and($note->folder->name)->toBe('2027');
});

it('gives a note created in the calendar the chosen day – but not one created in a folder’s menu', function (): void {
    $folder = app(Folders::class)->create(null, 'Projekte');
    $workspace = Livewire::test(Workspace::class)->set('view', 'calendar:2026-11-20');

    $workspace->call('createNote');
    expect(Note::sole()->date)->toBe('2026-11-20');

    $workspace->set('view', 'calendar:2026-11-20')->call('createNote', $folder->id);
    expect(Note::where('folder_id', $folder->id)->sole()->date)->toBeNull();
});

it('keeps the open note when another day is chosen', function (): void {
    $note = app(Notes::class)->create(null, 'Offen');
    Livewire::test(Workspace::class)->set('view', 'calendar:2026-11-04')->set('note', $note->id)
        ->call('selectView', 'calendar:2026-11-05')->assertSet('note', $note->id)
        ->call('selectView', 'all')->assertSet('note', '');
});

it('sets and removes the date in the editor', function (): void {
    $note = app(Notes::class)->create(null, 'Termin');
    $editor = Livewire::test(NoteEditor::class, ['note' => $note->id]);

    $editor->call('setDate', '2026-11-12')->assertDispatched('note-revision');
    expect($note->refresh()->date)->toBe('2026-11-12');
    $editor->assertSee('Donnerstag, 12. November 2026');

    $editor->call('setDate', 'kein Datum');
    expect($note->refresh()->date)->toBeNull();
});

it('lets readers look but not tick – and keeps tasks in folders shared only for reading as they are', function (): void {
    $owner = $this->user;
    $shared = app(Folders::class)->create(null, 'Geteilt');
    $note = app(Notes::class)->create($shared->id, 'Liste', '- [ ] Aufgabe >2026-11-04');
    $writer = User::factory()->writer()->create();
    app(FolderSharing::class)->update($owner, $shared, FolderAudience::Restricted, [$writer->id => false]);

    $this->actingAs($writer);
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->assertSee('Aufgabe')
        ->call('toggleTask', $note->id, 0, 'Aufgabe', true)
        ->assertDispatched('access-denied');
    expect($note->refresh()->markdown)->toBe('- [ ] Aufgabe >2026-11-04');

    $this->actingAs(User::factory()->reader()->create());
    Livewire::test(NoteList::class, ['view' => 'calendar:2026-11-04', 'note' => ''])
        ->call('toggleTask', $note->id, 0, 'Aufgabe', true)->assertForbidden();
});

it('takes the date along in the backup and the Markdown export, and reads it from Markdown files', function (): void {
    $note = app(Notes::class)->create(null, 'Termin', 'Text', date: '2026-11-12');

    $json = app(BackupExport::class)->json();
    $note->forceDelete();
    app(LegacyImport::class)->fromJson($json);
    expect(Note::where('title', 'Termin')->sole()->date)->toBe('2026-11-12');

    $path = (string) tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, $this->get(route('export.app', 'markdown'))->assertOk()->streamedContent());
    $zip = new ZipArchive;
    $zip->open($path);
    expect((string) $zip->getFromName('Termin.md'))->toContain("\ndate: 2026-11-12\n");
    $zip->close();
    unlink($path);

    app(MarkdownImport::class)->import([['title' => '2026-11-05', 'markdown' => 'x', 'date' => '2026-11-05'], ['title' => 'Falsch', 'markdown' => 'y', 'date' => 'morgen']]);
    expect(Note::where('title', '2026-11-05')->sole()->date)->toBe('2026-11-05')
        ->and(Note::where('title', 'Falsch')->sole()->date)->toBeNull();
});

it('lets MCP read the calendar and give notes a day', function (): void {
    $registry = app(ToolRegistry::class);
    $run = fn (string $tool, array $arguments): string => ($proposal = $registry->evaluate($tool, (string) json_encode($arguments), true)) instanceof Proposal
        ? ($proposal->run)() : $proposal;

    $run('createNote', ['title' => 'Zahnarzt', 'date' => '2026-11-12']);
    $note = Note::where('title', 'Zahnarzt')->sole();
    expect($note->date)->toBe('2026-11-12')
        ->and($run('createNote', ['title' => 'Falsch', 'date' => '12.11.2026']))->toContain('JJJJ-MM-TT');

    app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot >2026-11-13');
    $listing = $run('listCalendar', ['from' => '2026-11-10', 'to' => '2026-11-15']);
    expect($listing)->toContain('Zahnarzt')->toContain('datum: 2026-11-12')->toContain('2026-11-13 [ ] Angebot')
        ->and($run('listCalendar', ['from' => '2026-11-10', 'to' => '2027-11-10']))->toContain('92 Tage');

    $run('updateNote', ['noteId' => $note->id, 'date' => '']);
    expect($note->refresh()->date)->toBeNull();
});

it('formats days in the current language', function (): void {
    expect(Day::long('2026-11-04'))->toBe('Mittwoch, 4. November 2026')
        ->and(Day::short('2026-11-04'))->toBe('4. Nov')
        ->and(Day::short('2025-11-04'))->toBe('04.11.2025')
        ->and(Day::valid('2026-02-29'))->toBeNull()
        ->and(Day::valid('2028-02-29'))->toBe('2028-02-29');
});
