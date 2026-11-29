<?php

declare(strict_types=1);

use App\Models\Mention;
use App\Models\User;
use App\Services\Notes\Notes;

/*
 * A mention in the real editor: a click on "@Uwe" calls someone else instead –
 * the new person gets the inbox entry, the old one loses it.
 */

it('calls someone else when the mention is clicked – and takes the old call back', function (): void {
    $me = signIn();
    $uwe = User::factory()->create(['name' => 'Uwe']);
    $lea = User::factory()->create(['name' => 'Lea']);
    $note = app(Notes::class)->create(null, 'Plan', "Bitte [@Uwe](person:{$uwe->id}) prüfen");
    Mention::create(['note_id' => $note->id, 'from_user_id' => $me->id, 'to_user_id' => $uwe->id, 'title' => 'Plan', 'excerpt' => '']);
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->click('.editor__content a.mention')
        ->assertSee('Stattdessen benachrichtigen')
        ->click(menuItem('Lea'));

    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, "[@Lea](person:{$lea->id})"));
    eventually($page, fn (): bool => Mention::where('to_user_id', $lea->id)->exists() && ! Mention::where('to_user_id', $uwe->id)->exists());
    $page->assertSee('Lea findet die Notiz jetzt im Posteingang.')->assertNoJavaScriptErrors();
});
