<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Enums\Language;
use App\Models\User;
use App\Settings\InstanceSettings;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\On;
use Pest\Browser\Api\PendingAwaitablePage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest
|--------------------------------------------------------------------------
|
| Feature tests run on the application (fresh in-memory database per test).
| Browser tests do too, but drive the built frontend in a real Chromium –
| they need `npm run build` and `npx playwright install chromium`.
| Unit tests stay plain PHP; a unit test that needs the application opts in
| with `pest()->extend(TestCase::class)` itself.
|
*/

pest()->extend(TestCase::class)->in('Feature');

pest()->extend(TestCase::class)
    ->beforeEach(function (): void {
        // The browser needs the real assets, not the stub TestCase sets up.
        $this->withVite();
        // Chromium asks for "en-US" – the instance speaks German unless a test chooses otherwise (App\Support\Locale).
        app(InstanceSettings::class)->setLanguage(Language::German);
    })
    ->in('Browser');

/*
|--------------------------------------------------------------------------
| Browser helpers
|--------------------------------------------------------------------------
*/

/** Signs in for the next page visits – as a new admin named Dennis unless an account is given. */
/**
 * Switches the AI-Assistant on, as an admin would by choosing a service – every
 * instance starts with it off. Nothing is asked: tests fake or skip the answers.
 */
function assistantOn(): void
{
    $settings = app(InstanceSettings::class);
    $settings->setSecret(AiProvider::Mistral, 'test-key');
    $settings->setChatProvider(AiProvider::Mistral);
}

function signIn(?User $user = null): User
{
    $user ??= User::factory()->create(['name' => 'Dennis']);
    test()->actingAs($user);

    return $user;
}

/**
 * Opens the page as someone who has already seen the welcome tour and the news
 * of the latest update – both would cover everything on a first visit. `newsSeen`
 * sorts after every release id (resources/js/ui/whats-new.ts). Takes a configured visit as well, such
 * as `visit('/')->on()->mobile()`.
 */
function withoutTour(PendingAwaitablePage|On $visit): AwaitableWebpage
{
    // A configured visit opens a new page on every call – hold on to one.
    $page = $visit->wait(0);
    $page->script("localStorage.setItem('notizen-einstellungen', JSON.stringify({ tourDone: true, newsSeen: 'zzz' }))");

    return $page->refresh();
}

/** A row of the open popover menu, matched by its exact label. */
function menuItem(string $label): string
{
    return sprintf('internal:role=menuitem[name="%s"s]', $label);
}

/**
 * Waits until `$check` holds: the app saves in the background, and the test
 * server only answers the browser while the test waits on it.
 */
function eventually(AwaitableWebpage $page, Closure $check, float $seconds = 5.0): void
{
    $deadline = microtime(true) + $seconds;
    while (! $check() && microtime(true) < $deadline) {
        $page->wait(0.2);
    }
    expect($check())->toBeTrue();
}
