<?php

declare(strict_types=1);

use App\Support\Text\Excerpt;
use App\Support\Text\Markdown;
use App\Support\Text\Words;

it('turns Markdown into plain text for the preview', function (string $markdown, string $plain): void {
    expect(Markdown::plainText($markdown))->toBe($plain);
})->with([
    'headings, lists, links, images' => ["# Titel\n\n- Punkt eins\n- [x] erledigt\n\n[Link](https://x) **fett** ![Bild](bild:bi_123)", 'Titel Punkt eins erledigt Link fett'],
    'note links show their label' => ['Siehe [[nt_1|Plan]] und [[Ohne]]', 'Siehe Plan und Ohne'],
    'code blocks go' => ["Vor\n```php\necho 1;\n```\nNach", 'Vor Nach'],
    'tables become dotted rows' => ["| A | B |\n| --- | --- |\n| 1 | 2 |", 'A · B 1 · 2'],
    'quotes, numbers, rules, HTML' => ["> Zitat\n\n1. Erstens\n\n---\n\n<b>fett</b> ==markiert==", 'Zitat Erstens fett markiert'],
]);

it('keeps the answer of a block to reveal in the text, but out of the preview', function (): void {
    $card = "Vor\n\n> [!spoiler]- Hauptstadt von **Australien**?\n> Canberra\n>\n> - [ ] merken\n\nNach";

    expect(Markdown::plainText($card))->toBe('Vor Hauptstadt von Australien? Canberra merken Nach')
        ->and(Markdown::plainText(Markdown::covered($card)))->toBe('Vor Hauptstadt von Australien? Nach')
        ->and(Markdown::covered("> [!note]+ Offen\n> bleibt"))->toBe("> [!note]+ Offen\n> bleibt");
});

it('turns blocks to reveal into quotes under a bold title where nothing folds', function (): void {
    expect(Markdown::spoilersAsQuotes("> [!spoiler]- Frage?\n> Antwort"))->toBe("> **Frage?**\n>\n> Antwort")
        ->and(Markdown::spoilersAsQuotes('> > [!faq]-'))->toBe("> > **Faq**\n> >");
});

it('shortens long previews with an ellipsis', function (): void {
    expect(Markdown::plainText(str_repeat('wort ', 50), 12))->toBe('wort wort wo…');
});

it('counts words of the plain text', function (): void {
    expect(Markdown::wordCount('# Zwei Wörter'))->toBe(2)
        ->and(Markdown::wordCount("```\ncode\n```"))->toBe(0);
});

it('finds the referenced images and attachments once each', function (): void {
    $markdown = '![a](bild:bi_1) ![b](bild:bi_1) [Datei](datei:at_2) ![nicht](datei:at_3) [@Lea](person:7) [@Lea](person:7)';

    expect(Markdown::imageIds($markdown))->toBe(['bi_1'])
        ->and(Markdown::attachmentIds($markdown))->toBe(['at_2']);
});

it('splits input into words', function (): void {
    expect(Words::of('Möhre, Kartoffel-Suppe_2  !'))->toBe(['Möhre', 'Kartoffel', 'Suppe_2'])
        ->and(Words::of(' – '))->toBe([]);
});

it('cuts an excerpt around the first matching word', function (): void {
    $markdown = str_repeat('Anfang ', 10).'**Kaution** beträgt drei Monatsmieten.';

    expect(Excerpt::around($markdown, 'gibt es nicht kaution'))->toBe('…fang Anfang Anfang Anfang Anfang Anfang Kaution beträgt drei Monatsmieten.')
        ->and(Excerpt::around($markdown, 'Anfang', 20))->toBe('Anfang Anfang Anfang…')
        ->and(Excerpt::around('Kurz', 'fehlt'))->toBe('Kurz')
        ->and(Excerpt::contains('Die **Möhre**', 'möhre'))->toBeTrue()
        ->and(Excerpt::contains('Die Möhre', 'Kohl'))->toBeFalse();
});
