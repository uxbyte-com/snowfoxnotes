<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Note;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;

beforeEach(function (): void {
    signIn();
});

it('creates a folder and names it in place', function (): void {
    $page = withoutTour(visit('/'));

    $page->click('.create-button')
        ->click(menuItem('Ordner'))
        ->assertPresent('.rename-input')
        ->type('.rename-input', 'Arbeit')
        ->keys('.rename-input', 'Enter');

    eventually($page, fn (): bool => Folder::where('name', 'Arbeit')->exists());
    $page->assertSeeIn('.sidebar', 'Arbeit');
});

it('moves a note into a folder from its menu', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $note = app(Notes::class)->create(null, 'Plan');
    $page = withoutTour(visit('/'));

    $page->rightClick('.note-card')
        ->click(menuItem('Verschieben nach'))
        ->click(menuItem('Arbeit'));

    eventually($page, fn (): bool => $note->fresh()?->folder_id === $folder->id);
    $page->assertSeeIn('.note-card__location', 'Arbeit');
});

it('drags a note onto a folder', function (): void {
    $folder = app(Folders::class)->create(null, 'Arbeit');
    $note = app(Notes::class)->create(null, 'Plan');
    $page = withoutTour(visit('/'));

    $page->drag('.note-card', '[data-dnd-zone="folder:'.$folder->id.'"]');

    eventually($page, fn (): bool => $note->fresh()?->folder_id === $folder->id);
});

it('takes a note to the trash and brings it back', function (): void {
    $note = app(Notes::class)->create(null, 'Alte Liste');
    $page = withoutTour(visit('/'));

    $page->rightClick('.note-card')
        ->click(menuItem('In den Papierkorb'));
    eventually($page, fn (): bool => Note::onlyTrashed()->whereKey($note->id)->exists());
    $page->assertDontSee('Alte Liste');

    $page->click('.sidebar .row:has-text("Papierkorb")')
        ->assertSeeIn('.note-card', 'Alte Liste')
        ->rightClick('.note-card')
        ->click(menuItem('Wiederherstellen'));
    eventually($page, fn (): bool => Note::whereKey($note->id)->exists());
});

it('finds notes by their content, umlauts or not', function (): void {
    app(Notes::class)->create(null, 'Gemüse', 'Die Möhre ist orange.');
    app(Notes::class)->create(null, 'Anderes', 'Nichts davon.');
    $page = withoutTour(visit('/'));

    $page->type('.search__input', 'mohre')
        ->assertCount('.note-card', 1)
        ->assertSeeIn('.note-card', 'Gemüse')
        ->assertPresent('.note-card mark');
});
