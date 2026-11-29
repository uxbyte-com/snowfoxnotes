<?php

declare(strict_types=1);

use App\Support\Text\NoteLinks;

it('formats a link with a clean label', function (string $label, string $link): void {
    expect(NoteLinks::format('nt_1', $label))->toBe($link);
})->with([
    'plain' => ['Plan', '[[nt_1|Plan]]'],
    'brackets and pipes' => ['A [b] | c', '[[nt_1|A b c]]'],
    'empty' => ['  ', '[[nt_1|Notiz]]'],
]);

it('lists link targets with a label, once each', function (): void {
    expect(NoteLinks::targets('[[a|x]] [[b]] [[a|y]] [[c|]]'))->toBe(['a', 'c'])
        ->and(NoteLinks::targets('ohne Verweise'))->toBe([]);
});

it('brings labels up to the current titles and reports missing targets', function (): void {
    $result = NoteLinks::refresh('[[a|Alt]] [[b|Weg]] [[frei]]', ['a' => 'Neu']);

    expect($result)->toBe(['markdown' => '[[a|Neu]] [[b|Weg]] [[frei]]', 'missing' => ['b']]);
});

it('keeps the label when the current title is empty', function (): void {
    expect(NoteLinks::refresh('[[a|Alt]]', ['a' => ' '])['markdown'])->toBe('[[a|Alt]]');
});
