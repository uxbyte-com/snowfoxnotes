<?php

declare(strict_types=1);

use App\Models\Note;
use App\Services\Notes\Notes;
use App\Support\Day;

/*
 * The calendar in the real browser: a task ticked off on its day, a daily
 * note created there and given another day in the editor.
 */

beforeEach(function (): void {
    signIn();
});

it('ticks a task on its day, creates the daily note and moves it to another day', function (): void {
    $today = Day::today();
    $later = now()->addDays(3)->format('Y-m-d');
    $list = app(Notes::class)->create(null, 'Projekt', '- [ ] Angebot schicken >'.$today);
    $page = withoutTour(visit('/'));

    $page->click('.sidebar .row:has-text("Kalender")')
        ->assertSee('Angebot schicken')
        ->check('.calendar-task__box');
    eventually($page, fn (): bool => str_starts_with((string) $list->refresh()->markdown, '- [x] Angebot schicken'));

    $page->click('button:has-text("Tagesnotiz anlegen")');
    eventually($page, fn (): bool => Note::where('date', $today)->exists());

    $page->fill('.date-chip__input', $later);
    eventually($page, fn (): bool => Note::where('date', $later)->exists());
    $page->assertSee(Day::long($later))->assertNoJavaScriptErrors();
});

it('gives a task its day in the editor – from the ">" menu, and a click on it changes it', function (): void {
    $tomorrow = now()->addDay()->format('Y-m-d');
    $later = now()->addDays(10)->format('Y-m-d');
    $note = app(Notes::class)->create(null, 'Einkauf', '- [ ] Milch');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->click('.editor__content .ProseMirror p')
        ->keys('.editor__content .ProseMirror', ['End'])
        ->typeSlowly('.editor__content .ProseMirror', ' >', 20)
        // "Heute" always – "Nächster Montag" is tomorrow on a Sunday, and the menu names each day once.
        ->assertSee('Heute')
        ->click('.slash-menu__item:has-text("Morgen")');
    eventually($page, fn (): bool => $note->fresh()?->markdown === '- [ ] Milch >'.$tomorrow);

    // A click on the marked day opens the picker – another day replaces it.
    $page->click('.editor__content .date-token')
        ->assertSee('Termin ändern')
        ->fill('.dialog input[type="date"]', $later)
        ->click('.dialog button[type="submit"]');
    eventually($page, fn (): bool => $note->fresh()?->markdown === '- [ ] Milch >'.$later);

    // "Termin entfernen" takes it away again, with its space.
    $page->click('.editor__content .date-token')
        ->click('.dialog button:has-text("Termin entfernen")');
    eventually($page, fn (): bool => $note->fresh()?->markdown === '- [ ] Milch');
    $page->assertNoJavaScriptErrors();
});

it('makes a line a task with a day from the toolbar', function (): void {
    $note = app(Notes::class)->create(null, 'Steuer', 'Belege sammeln');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->click('.editor__content .ProseMirror p')
        ->click('.tool[aria-label="Einfügen"]')
        ->click(menuItem('Aufgabe mit Termin'))
        ->click('.day-dialog__choice:has-text("In einer Woche")');
    eventually($page, fn (): bool => $note->fresh()?->markdown === '- [ ] Belege sammeln >'.now()->addWeek()->format('Y-m-d'));
    $page->assertNoJavaScriptErrors();
});
