<?php

declare(strict_types=1);

use App\Services\Notes\Notes;

beforeEach(function (): void {
    signIn();
    app(Notes::class)->create(null, 'Plan', "## Heute\n\n- [ ] Einkaufen\n- [x] Sport", ['projekt']);
});

it('opens every page without errors', function (string $path): void {
    withoutTour(visit($path))->assertNoJavaScriptErrors();
})->with([
    'all notes' => '/',
    'pinned' => '/?ansicht=pinned',
    'media library' => '/?ansicht=media',
    'trash' => '/?ansicht=trash',
    'label' => '/?ansicht=tag:projekt',
    'account settings' => '/einstellungen?bereich=account',
    'appearance settings' => '/einstellungen?bereich=appearance',
    'reading settings' => '/einstellungen?bereich=reading',
    'accessibility settings' => '/einstellungen?bereich=accessibility',
    'device settings' => '/einstellungen?bereich=device',
    'assistant settings' => '/einstellungen?bereich=ai',
    'data settings' => '/einstellungen?bereich=data',
    'backup settings' => '/einstellungen?bereich=backup',
    'members settings' => '/einstellungen?bereich=members',
    'invites settings' => '/einstellungen?bereich=invites',
    'system settings' => '/einstellungen?bereich=system',
    'help' => '/hilfe',
    'offline view' => '/offline',
]);

it('opens the app in dark mode', function (): void {
    withoutTour(visit('/')->inDarkMode())
        ->assertScript("getComputedStyle(document.body).backgroundColor !== 'rgb(255, 255, 255)'")
        ->assertNoJavaScriptErrors();
});

it('narrows the columns on small desktop windows', function (): void {
    $page = withoutTour(visit('/'));

    $page->resize(1000, 800)
        ->assertScript("document.querySelector('.sidebar').getBoundingClientRect().width <= 250")
        ->assertScript('document.documentElement.scrollWidth <= innerWidth');
});

it('shows every screenshot of the manual and jumps to a chapter', function (): void {
    $page = withoutTour(visit('/hilfe'));

    // The images load lazily – scroll once through the whole page.
    $page->script('document.querySelectorAll(".help img").forEach((image) => image.loading = "eager")');
    $page->wait(1)
        ->assertNoBrokenImages()
        ->click('.help__toc-link[href="#handy"]')
        ->wait(1)
        ->assertScript("Math.abs(document.getElementById('handy').getBoundingClientRect().top) < 120");
});
