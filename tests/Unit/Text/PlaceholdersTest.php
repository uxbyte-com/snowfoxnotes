<?php

declare(strict_types=1);

use App\Support\Text\Placeholders;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Dates are written in the current language and the configured time zone – that needs the application.
pest()->extend(TestCase::class);

it('fills known placeholders and leaves unknown ones', function (): void {
    $monday = Carbon::create(2026, 8, 24, 15, 9);

    expect(Placeholders::fill('{{datum}} | {{ Datum-Kurz }} | {{iso}} | {{zeit}} | {{wochentag}} | KW {{kw}} | {{monat}} {{jahr}} | {{unbekannt}}', $monday))
        ->toBe('24. August 2026 | 24.08.2026 | 2026-08-24 | 15:09 | Montag | KW 35 | August 2026 | {{unbekannt}}');
});

it('moves any placeholder by days – that is how templates date their tasks', function (): void {
    $monday = Carbon::create(2026, 8, 24, 15, 9);

    expect(Placeholders::fill('- [ ] Wiederholen >{{iso+7}} · {{ datum - 1 }} · {{datum-kurz+8}} · {{wochentag+2}} · KW {{kw+7}} · {{iso-366}}', $monday))
        ->toBe('- [ ] Wiederholen >2026-08-31 · 23. August 2026 · 01.09.2026 · Mittwoch · KW 36 · 2025-08-23')
        ->and($monday->toDateString())->toBe('2026-08-24')
        ->and(Placeholders::fill('{{unbekannt+3}} {{iso+99999}}', $monday))->toBe('{{unbekannt+3}} {{iso+99999}}');
});

it('describes every placeholder with an example of its output', function (): void {
    $monday = Carbon::create(2026, 8, 24, 15, 9);

    foreach (Placeholders::all() as $placeholder) {
        expect(($placeholder['resolve'])($monday))->toBe($placeholder['description']);
    }
});

it('returns text without placeholders untouched', function (): void {
    expect(Placeholders::fill('Nur Text'))->toBe('Nur Text');
});
