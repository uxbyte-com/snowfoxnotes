<?php

declare(strict_types=1);

use App\Models\Note;
use App\Services\Notes\Notes;

beforeEach(function (): void {
    signIn();
    app(Notes::class)->create(null, 'Packliste', 'Reisepass, Ladegerät');
});

it('works through list, drawer and note on a phone', function (): void {
    $page = withoutTour(visit('/')->on()->mobile());

    $page->assertVisible('.plus-fab')
        ->click('button[aria-label="Ordner öffnen"]')
        ->assertAttribute('.sidebar', 'data-open', 'true')
        ->click('.sidebar .row:has-text("Alle Notizen")')
        ->assertAttributeMissing('.sidebar', 'data-open')
        ->click('.note-card:has-text("Packliste")')
        ->assertVisible('.editor__title')
        ->assertSeeIn('.editor__content', 'Reisepass')
        ->click('.editor .back-button')
        ->assertVisible('.note-card')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
});

it('creates a note from the plus button on a phone', function (): void {
    $page = withoutTour(visit('/')->on()->mobile());

    $page->click('.plus-fab')
        ->click(menuItem('Neue Notiz'));

    eventually($page, fn (): bool => Note::count() === 2);
    $page->assertVisible('.editor__title')
        ->assertNoJavaScriptErrors();
});

it('changes a block from the toolbar on a phone, whose menus are dialogs', function (): void {
    $note = Note::where('title', 'Packliste')->firstOrFail();
    $page = withoutTour(visit('/?notiz='.$note->id)->on()->mobile());

    $page->click('.editor__content .ProseMirror p')
        ->click('.tool--wide')
        ->click(menuItem('Überschrift 1'));
    eventually($page, fn (): bool => str_starts_with((string) $note->fresh()?->markdown, '# Reisepass'));

    $page->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
});
