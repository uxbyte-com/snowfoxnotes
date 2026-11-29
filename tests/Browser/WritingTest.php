<?php

declare(strict_types=1);

use App\Enums\VersionReason;
use App\Models\Note;
use App\Services\Notes\Notes;

beforeEach(function (): void {
    signIn();
});

it('writes a new note and still has it after a reload', function (): void {
    $page = withoutTour(visit('/'));

    $page->click('.create-button')
        ->click(menuItem('Notiz'))
        ->type('.editor__title', 'Einkauf')
        ->typeSlowly('.editor__content .ProseMirror', 'Milch und Brot', 10);

    eventually($page, fn (): bool => str_contains((string) Note::where('title', 'Einkauf')->value('markdown'), 'Milch und Brot'));

    $page->refresh()
        ->assertValue('.editor__title', 'Einkauf')
        ->assertSeeIn('.editor__content', 'Milch und Brot')
        ->assertSeeIn('.note-card', 'Einkauf')
        ->assertNoJavaScriptErrors();
});

it('gives a note a label', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->type('.tag-input', 'Projekt')
        ->keys('.tag-input', 'Enter');

    eventually($page, fn (): bool => $note->fresh()?->tags() === ['projekt']);
    $page->assertSeeIn('.editor__tags', '#projekt')
        ->assertSeeIn('.sidebar', 'projekt');
});

it('keeps typing that follows a new title without a conflict', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Anfang');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->type('.editor__title', 'Plan B');
    eventually($page, fn (): bool => $note->fresh()?->title === 'Plan B');
    $page->click('.editor__content .ProseMirror')
        ->keys('.editor__content .ProseMirror', ['End'])
        ->typeSlowly('.editor__content .ProseMirror', ' und weiter', 10);

    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, 'und weiter'));
    expect($note->versions()->where('reason', VersionReason::Conflict)->exists())->toBeFalse();
});

it('draws diagrams, formulas in them too', function (): void {
    $note = app(Notes::class)->create(null, 'Ablauf', <<<'MD'
        ```mermaid
        flowchart LR
            A[Bestellung] --> B{Bezahlt?}
            B --> C["$$x^2$$"]
        ```
        MD);
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->assertPresent('.note-diagram__image svg')
        ->assertPresent('.note-diagram__image .katex')
        ->assertMissing('.note-diagram__error')
        ->assertNoJavaScriptErrors();
});

it('keeps a single toolbar and the same editor while the title changes', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $page = withoutTour(visit('/?notiz='.$note->id));
    $page->script("document.querySelector('.editor__content .ProseMirror').dataset.probe = 'first'");

    $page->click('.editor__title')
        ->type('.editor__title', 'Plan B');
    eventually($page, fn (): bool => $note->fresh()?->title === 'Plan B');
    $page->click('.editor__title')
        ->type('.editor__title', 'Plan C');
    eventually($page, fn (): bool => $note->fresh()?->title === 'Plan C');

    $page->assertCount('.editor__bars', 1)
        ->assertCount('.findbar', 1)
        ->assertAttribute('.editor__content .ProseMirror', 'data-probe', 'first');
});

it('covers the answer of a block to reveal – every time the note opens, without changing it', function (): void {
    $note = app(Notes::class)->create(null, 'Karteikarten', "> [!spoiler]- Hauptstadt von Australien?\n> Canberra");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->assertSeeIn('.spoiler summary', 'Hauptstadt von Australien?')
        ->assertMissing('.spoiler [data-type="detailsContent"]:visible')
        ->click('.spoiler__toggle')
        ->assertSeeIn('.spoiler [data-type="detailsContent"]', 'Canberra')
        ->assertAttribute('.spoiler__toggle', 'aria-expanded', 'true');

    $page->wait(1.2)->refresh()
        ->assertMissing('.spoiler [data-type="detailsContent"]:visible')
        ->assertNoJavaScriptErrors();
    expect($note->fresh()?->markdown)->toBe("> [!spoiler]- Hauptstadt von Australien?\n> Canberra")
        ->and($note->versions()->count())->toBe(0);
});

it('writes a block to reveal from the slash menu – open, so the answer follows the question', function (): void {
    $note = app(Notes::class)->create(null, 'Lernen', '');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->click('.editor__content .ProseMirror')
        ->typeSlowly('.editor__content .ProseMirror', '/aufdeck', 20)
        ->keys('.editor__content .ProseMirror', 'Enter')
        ->typeSlowly('.editor__content .ProseMirror', 'Frage', 20)
        ->keys('.editor__content .ProseMirror', 'Enter')
        ->typeSlowly('.editor__content .ProseMirror', 'Antwort', 20);

    eventually($page, fn (): bool => $note->fresh()?->markdown === "> [!spoiler]- Frage\n> Antwort");
    $page->assertNoJavaScriptErrors();
});

it('changes a block with the grip and keeps undo out of its menu', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "Erster Absatz\n\nZweiter Absatz");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button--grip')
        ->assertMissing(menuItem('Widerrufen'))
        ->assertMissing(menuItem('Einfügen'))
        ->assertMissing('.bubble-menu')
        ->click(menuItem('Format'))
        ->click(menuItem('Fett'));
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, '**Erster Absatz**'));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Überschrift 2'));
    eventually($page, fn (): bool => str_starts_with((string) $note->fresh()?->markdown, '## '));

    $page->assertNoJavaScriptErrors();
});

it('duplicates and deletes a block with the grip', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "Erster Absatz\n\nZweiter Absatz");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Duplizieren'));
    eventually($page, fn (): bool => $note->fresh()?->markdown === "Erster Absatz\n\nErster Absatz\n\nZweiter Absatz");

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Löschen'));
    eventually($page, fn (): bool => $note->fresh()?->markdown === "Erster Absatz\n\nZweiter Absatz");

    $page->assertNoJavaScriptErrors();
});

it('duplicates a whole list and a table', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "- eins\n- zwei\n\n| A | B |\n| --- | --- |\n| 1 | 2 |");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror ul li:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Duplizieren'));
    eventually($page, fn (): bool => substr_count((string) $note->fresh()?->markdown, 'zwei') === 2);

    $page->hover('.editor__content .ProseMirror table td:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Duplizieren'));
    eventually($page, fn (): bool => substr_count((string) $note->fresh()?->markdown, '| A | B |') === 2);

    $page->assertNoJavaScriptErrors();
});

it('leaves an empty line when the only block is deleted', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Einziger Absatz');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button--grip')
        ->click(menuItem('Löschen'));
    eventually($page, fn (): bool => $note->fresh()?->markdown === '');

    $page->wait(0.3)->typeSlowly('.editor__content .ProseMirror', 'Neu', 20);
    eventually($page, fn (): bool => $note->fresh()?->markdown === 'Neu');
    $page->assertNoJavaScriptErrors();
});

it('offers no formatting for a code block', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "```\nzeile\n```");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror pre')
        ->click('.block-handle__button--grip')
        ->assertPresent(menuItem('Text'))
        ->assertMissing(menuItem('Format'))
        ->assertNoJavaScriptErrors();
});

it('adds below a block with the plus, from the same list as the slash menu', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "Erster Absatz\n\nZweiter Absatz");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button:not(.block-handle__button--grip)')
        ->assertPresent(menuItem('Überschrift 1'))
        ->assertMissing(menuItem('Format'))
        ->assertMissing(menuItem('Widerrufen'))
        ->click(menuItem('Trennlinie'));
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, "Erster Absatz\n\n---\n\nZweiter Absatz"));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button:not(.block-handle__button--grip)')
        ->click(menuItem('Überschrift 2'))
        ->wait(0.3) // The editor takes the focus back a frame later.
        ->typeSlowly('.editor__content .ProseMirror', 'Neu', 20);
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, "Erster Absatz\n\n## Neu"));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button:not(.block-handle__button--grip)')
        ->click(menuItem('Tabelle'));
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, '| ---'));

    expect($note->fresh()?->markdown)->toStartWith('Erster Absatz');
    $page->assertNoJavaScriptErrors();
});

it('scrolls the long menu of the plus in a low window', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Mein Absatz');
    $page = withoutTour(visit('/?notiz='.$note->id))->resize(1200, 420);

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button:not(.block-handle__button--grip)')
        ->click(menuItem('Trennlinie'));
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, '---'));

    $page->assertNoJavaScriptErrors();
});

it('leaves no empty line behind when the menu of the plus is closed', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', "Erster Absatz\n\nZweiter Absatz");
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->hover('.editor__content .ProseMirror p:first-child')
        ->click('.block-handle__button:not(.block-handle__button--grip)')
        ->assertPresent(menuItem('Tabelle'));
    $page->script("window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))");
    $page->assertMissing(menuItem('Tabelle'));

    expect($page->script("document.querySelectorAll('.editor__content .ProseMirror > p').length"))->toBe(2);
    $page->assertNoJavaScriptErrors();
});

it('shows the same formats over a selection as in the toolbar', function (): void {
    assistantOn();
    $note = app(Notes::class)->create(null, 'Plan', 'Mein Absatz');
    $page = withoutTour(visit('/?notiz='.$note->id));
    $page->click('.editor__content .ProseMirror p')->keys('.editor__content .ProseMirror', 'ControlOrMeta+a')->assertPresent('.bubble-menu .tool');
    $labels = fn (string $bar): array => $page->script("[...document.querySelectorAll('{$bar} .tool')].map((tool) => tool.getAttribute('aria-label'))");

    $formats = ['Fett', 'Kursiv', 'Unterstrichen', 'Durchgestrichen', 'Hervorheben', 'Code', 'Link'];
    expect($labels('.bubble-menu'))->toBe([...$formats, 'Notiz verlinken', 'Mit KI bearbeiten'])
        ->and(array_slice($labels('.editor__toolbar:not(.editor__toolbar--table)'), 1, 7))->toBe($formats)
        ->and($page->script("document.querySelector('.bubble-menu').lastElementChild.className"))->not->toContain('divider');
    $page->assertNoJavaScriptErrors();
});

it('offers no AI over a selection while the AI-Assistant is off', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Mein Absatz');
    $page = withoutTour(visit('/?notiz='.$note->id));
    $page->click('.editor__content .ProseMirror p')->keys('.editor__content .ProseMirror', 'ControlOrMeta+a')->assertPresent('.bubble-menu .tool');

    expect($page->script("[...document.querySelectorAll('.bubble-menu .tool')].map((tool) => tool.getAttribute('aria-label'))"))->not->toContain('Mit KI bearbeiten')
        ->and($page->script("document.querySelector('.bubble-menu').lastElementChild.className"))->not->toContain('divider');
    $page->assertMissing('.ai-fab')->assertNoJavaScriptErrors();
});

it('shows the block at the caret in the toolbar and changes it from there', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Mein Absatz');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->click('.editor__content .ProseMirror p')
        ->assertSeeIn('.tool--wide', 'Text')
        ->click('.tool--wide')
        ->click(menuItem('Überschrift 2'))
        ->assertSeeIn('.tool--wide', 'Überschrift 2');
    eventually($page, fn (): bool => $note->fresh()?->markdown === '## Mein Absatz');

    $page->click('.tool[aria-label="Einfügen"]')
        ->click(menuItem('Tabelle'));
    eventually($page, fn (): bool => str_contains((string) $note->fresh()?->markdown, '| ---'));
    $page->assertVisible('.editor__toolbar--table')
        ->assertNoJavaScriptErrors();
});

it('keeps every tool of the toolbar in reach next to two other columns', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $page = withoutTour(visit('/?notiz='.$note->id));

    $page->resize(1280, 800)
        ->assertScript("(() => { const bar = document.querySelector('.editor__toolbar'); return bar.scrollWidth <= bar.clientWidth })()")
        ->assertNoJavaScriptErrors();
});
