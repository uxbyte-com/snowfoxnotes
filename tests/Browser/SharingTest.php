<?php

declare(strict_types=1);

use App\Enums\FolderAudience;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;
use Illuminate\Support\Facades\DB;

/*
 * "Freigabe …" in a real browser: the folder menu opens the dialog, the
 * choice lands on the server, the sidebar shows who sees the folder.
 */

it('makes a folder private from its menu', function (): void {
    signIn();
    $folder = app(Folders::class)->create(null, 'Tagebuch');
    $page = withoutTour(visit('/'));

    $page->rightClick('.sidebar .row--folder:has-text("Tagebuch")')
        ->click(menuItem('Freigabe …'))
        ->assertSee('Wer sieht „Tagebuch“?')
        ->click('.sharing__mode:has-text("Nur ich")')
        ->click('.sharing button:has-text("Übernehmen")');

    eventually($page, fn (): bool => Folder::find($folder->id)?->isRestricted() === true);
    $page->assertPresent('.sidebar .row--folder:has-text("Tagebuch") .row__sharing');
});

it('shares a folder with one person for reading', function (): void {
    signIn();
    $mira = User::factory()->writer()->create(['name' => 'Mira']);
    $folder = app(Folders::class)->create(null, 'Steuer');
    $page = withoutTour(visit('/'));

    $page->rightClick('.sidebar .row--folder:has-text("Steuer")')
        ->click(menuItem('Freigabe …'))
        ->click('.sharing__mode:has-text("Bestimmte Personen")')
        ->select('select[aria-label="Zugriff für Mira"]', 'read')
        ->click('.sharing button:has-text("Übernehmen")');

    eventually($page, fn (): bool => DB::table('folder_shares')->where('folder_id', $folder->id)->where('user_id', $mira->id)->where('can_write', false)->exists());
});

it('asks before a note leaves a private folder for everyone – and stays put on "Abbrechen"', function (): void {
    $owner = signIn();
    $folder = app(Folders::class)->create(null, 'Tagebuch');
    $note = app(Notes::class)->create($folder->id, 'Geheimer Plan');
    app(FolderSharing::class)->update($owner, $folder, FolderAudience::Restricted);
    $page = withoutTour(visit('/?ansicht=folder:'.$folder->id));

    $page->rightClick('.note-card')
        ->click(menuItem('Verschieben nach'))
        ->click(menuItem('Oberste Ebene'))
        ->assertSee('Für andere sichtbar machen?')
        ->assertSee('Am neuen Ort sehen es alle auf dieser Instanz.')
        ->click('.dialog button:has-text("Abbrechen")');
    $page->wait(0.5);
    expect(Note::find($note->id)?->folder_id)->toBe($folder->id);

    $page->rightClick('.note-card')
        ->click(menuItem('Verschieben nach'))
        ->click(menuItem('Oberste Ebene'))
        ->click('.dialog button:has-text("Trotzdem verschieben")');
    eventually($page, fn (): bool => Note::find($note->id)?->folder_id === null);
});
