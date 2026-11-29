<?php

declare(strict_types=1);

use App\Services\Notes\Notes;

/** Whether two elements overlap on screen. */
function overlapping(string $first, string $second): string
{
    return <<<JS
        (() => {
            const a = document.querySelector('{$first}').getBoundingClientRect()
            const b = document.querySelector('{$second}').getBoundingClientRect()
            return a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom
        })()
        JS;
}

beforeEach(function (): void {
    signIn();
    assistantOn();
    $this->note = app(Notes::class)->create(null, 'Packliste', 'Reisepass, Ladegerät');
});

it('offers the assistant button on an upright tablet, clear of the plus button', function (): void {
    $page = withoutTour(visit('/')->on()->iPadMini());

    $page->assertVisible('.ai-fab')
        ->assertVisible('.plus-fab')
        ->assertScript(overlapping('.ai-fab', '.plus-fab'), false)
        ->click('.ai-fab')
        ->assertVisible('.ai-panel')
        ->assertNoJavaScriptErrors();
});

it('lets the opened assistant panel be used on an upright tablet', function (): void {
    $page = withoutTour(visit('/')->on()->iPadMini());

    // The panel lives inside the locked columns – it must still take touches.
    $page->click('.ai-fab')
        ->assertScript("getComputedStyle(document.querySelector('.ai-panel')).pointerEvents !== 'none'")
        ->click('.ai-panel button[aria-label="Schließen"]')
        ->assertVisible('.ai-fab');
});

it('keeps the assistant button clear of the editor toolbar on a tablet', function (): void {
    $page = withoutTour(visit('/?notiz='.$this->note->id)->on()->iPadMini());

    $page->assertVisible('.ai-fab')
        ->assertScript(overlapping('.ai-fab', '.editor__toolbar'), false);
});

it('leaves the assistant button out on phones', function (): void {
    $page = withoutTour(visit('/')->on()->mobile());

    $page->assertScript("getComputedStyle(document.querySelector('.ai-fab')).display === 'none'");
});

it('shows the assistant button on phones when the device asks for it', function (): void {
    $page = visit('/')->on()->mobile()->wait(0);
    $page->script("localStorage.setItem('notizen-einstellungen', JSON.stringify({ tourDone: true, newsSeen: 'zzz', assistantAccess: 'button' }))");
    $page = $page->refresh();

    $page->assertVisible('.ai-fab')
        ->assertScript(overlapping('.ai-fab', '.plus-fab'), false)
        ->click('.ai-fab')
        ->assertVisible('.ai-panel');
});
