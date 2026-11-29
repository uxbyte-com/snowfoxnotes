<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;

it('signs in with name and password', function (): void {
    User::factory()->create(['name' => 'Dennis']);

    visit('/anmelden')
        ->type('input[autocomplete="username"]', 'Dennis')
        ->type('input[type="password"]', UserFactory::PASSWORD)
        ->click('button[type="submit"]')
        ->assertPathIs('/')
        ->assertSee('Alle Notizen')
        ->assertNoJavaScriptErrors();
});

it('turns a wrong password away', function (): void {
    User::factory()->create(['name' => 'Dennis']);

    visit('/anmelden')
        ->type('input[autocomplete="username"]', 'Dennis')
        ->type('input[type="password"]', 'falsch-geraten')
        ->click('button[type="submit"]')
        ->assertSee('Name, E-Mail oder Passwort stimmt nicht.')
        ->assertPathIs('/anmelden');
});

it('sends guests to the sign-in page', function (): void {
    User::factory()->create();

    visit('/')->assertPathIs('/anmelden');
});
