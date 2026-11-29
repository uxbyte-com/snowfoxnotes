<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Note;
use App\Models\Template;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;

/*
 * Templates in the real browser: saved from a folder's menu, described in the
 * gallery, used from "Neu" and from the gallery.
 */

beforeEach(function (): void {
    signIn();
});

it('saves a folder as template, describes it in the gallery and creates it from "Neu"', function (): void {
    $folder = app(Folders::class)->create(null, 'Projekt');
    app(Notes::class)->create($folder->id, 'Steckbrief', 'Ziel:');
    $page = withoutTour(visit('/'));

    $page->rightClick('.sidebar .row--folder:has-text("Projekt")')
        ->click(menuItem('Als Vorlage sichern …'))
        ->click('button[type=submit]:has-text("Sichern")');
    eventually($page, fn (): bool => Template::where('name', 'Projekt')->exists());

    $page = withoutTour(visit('/'));
    $page->click('.sidebar .row:has-text("Vorlagen")')
        ->click('.tile__open:has-text("Projekt")')
        ->assertSee('Legt den Ordner „Projekt“ an, mit 1 Notiz.')
        ->assertSee('Steckbrief')
        ->click('Beschreiben …')
        ->fill('[aria-label="Kategorie"]', 'Arbeit')
        ->click('button[type=submit]:has-text("Sichern")')
        ->assertSee('Vorlage „Projekt“ gesichert.')
        ->assertNoJavaScriptErrors();

    $page = withoutTour(visit('/'));
    $page->click('.create-button')
        ->click(menuItem('Aus Vorlage'))
        ->click(menuItem('Projekt'));
    eventually($page, fn (): bool => Folder::where('name', 'Projekt')->count() === 2);
    eventually($page, fn (): bool => Note::where('title', 'Steckbrief')->count() === 2);
    $page->assertNoJavaScriptErrors();
});

it('shows the templates that ship as pages, adds one and creates a note from it', function (): void {
    $page = withoutTour(visit('/?ansicht=templates&bereich=available'));

    $page->assertSee('Tagebuch')
        ->click('.tile__open:has-text("Tagebuch")')
        ->assertSee('Drei Dinge, für die ich dankbar bin')
        ->click('button:has-text("Zu meinen Vorlagen")');
    eventually($page, fn (): bool => Template::where('package_key', 'tagebuch')->exists());

    $page->click('button:has-text("Notiz anlegen")');
    eventually($page, fn (): bool => Note::where('title', 'like', '%, %')->whereHas('folder', fn ($folder) => $folder->where('name', now()->format('Y')))->exists());
    $page->assertPresent('.editor__title')->assertNoJavaScriptErrors();
});
