<?php

declare(strict_types=1);

use App\Support\Text\Folding;
use App\Support\Text\Highlight;

it('folds case and accents like the browser does', function (string $text, string $folded): void {
    expect(Folding::fold($text))->toBe($folded);
})->with(function (): array {
    $fixture = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/fold-cases.json'), true);

    return array_map(fn (array $case): array => [$case['text'], $case['folded']], array_column($fixture['cases'], null, 'text'));
});

it('finds matches at their original positions', function (): void {
    expect(Highlight::matches('Die Möhre und die Straße', 'mohre'))->toBe([[4, 9]])
        ->and(Highlight::matches('Straße', 'strasse'))->toBe([[0, 6]])
        ->and(Highlight::matches('aaa', 'a', limit: 2))->toBe([[0, 1], [1, 2]])
        ->and(Highlight::matches('Text', '  '))->toBe([]);
});

it('marks matches in escaped HTML', function (): void {
    expect(Highlight::html('Die Möhre <b>', 'mohre'))->toBe('Die <mark class="match">Möhre</mark> &lt;b&gt;')
        ->and(Highlight::html('<b>', 'fehlt'))->toBe('&lt;b&gt;');
});

it('cuts a snippet around the first match without starting mid-word', function (): void {
    $text = str_repeat('Anfang ', 10).'Kaution beträgt drei Monatsmieten.';

    expect(Highlight::snippet($text, 'kaution', 45))->toBe('…Anfang Anfang <mark class="match">Kaution</mark> beträgt drei Monatsmiet…')
        ->and(Highlight::snippet('Kurz', 'fehlt'))->toBe('Kurz');
});
