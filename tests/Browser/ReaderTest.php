<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Notes\Notes;

beforeEach(function (): void {
    // Content comes from someone who may write.
    test()->actingAs(User::factory()->create(['name' => 'Dennis']));
    $this->note = app(Notes::class)->create(null, 'Handbuch', 'Nur zum Lesen.', ['info']);
    signIn(User::factory()->reader()->create(['name' => 'Lea']));
});

it('lets a reader read but not change a note', function (): void {
    $page = withoutTour(visit('/?notiz='.$this->note->id));

    $page->assertSeeIn('.editor__content', 'Nur zum Lesen.')
        ->assertMissing('.create-button')
        ->assertMissing('button[aria-label="PDF hochladen"]')
        ->assertMissing('.tag-input')
        ->assertMissing('.tag-chip__remove')
        ->assertAttribute('.editor__title', 'readonly', '')
        ->assertAttribute('.editor__content .ProseMirror', 'contenteditable', 'false')
        ->assertNoJavaScriptErrors();
});

it('offers a reader no changing menu entries', function (): void {
    $page = withoutTour(visit('/'));

    $page->rightClick('.note-card')
        ->assertPresent(menuItem('Offline verfügbar'))
        ->assertMissing(menuItem('In den Papierkorb'))
        ->assertMissing(menuItem('Duplizieren'));
});

it('shows a reader only the own settings', function (): void {
    $page = withoutTour(visit('/einstellungen'));

    $page->assertSee('Dieses Gerät')
        ->assertDontSee('Mitglieder')
        ->assertDontSee('System');
});
