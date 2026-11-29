<?php

declare(strict_types=1);

use App\Models\Note;
use App\Services\Notes\Notes;

beforeEach(function (): void {
    signIn();
    foreach (['Eins', 'Zwei', 'Drei'] as $title) {
        app(Notes::class)->create(null, $title);
    }
});

it('pins several notes at once', function (): void {
    $page = withoutTour(visit('/'));

    $page->click('button[aria-label="Mehrere auswählen"]')
        ->click('.note-card:has-text("Eins")')
        ->click('.note-card:has-text("Zwei")')
        ->assertSee('2 ausgewählt')
        ->click('.bulkbar__action:has-text("Anheften")');

    eventually($page, fn (): bool => Note::where('pinned', true)->pluck('title')->sort()->values()->all() === ['Eins', 'Zwei']);
    $page->assertMissing('.bulkbar__action:visible');
});

it('selects everything and moves it to the trash', function (): void {
    $page = withoutTour(visit('/'));

    $page->click('button[aria-label="Mehrere auswählen"]')
        ->click('.text-button:text-is("Alle")')
        ->assertSee('3 ausgewählt')
        ->click('.bulkbar__action:has-text("Papierkorb")');

    eventually($page, fn (): bool => Note::count() === 0 && Note::onlyTrashed()->count() === 3);
    $page->assertSee('Keine Notizen');
});

it('leaves the selection with Escape', function (): void {
    $page = withoutTour(visit('/'));

    $page->click('button[aria-label="Mehrere auswählen"]')
        ->assertSee('Nichts ausgewählt')
        ->keys('.notelist', 'Escape')
        ->assertDontSee('Nichts ausgewählt')
        ->assertNoJavaScriptErrors();
});
