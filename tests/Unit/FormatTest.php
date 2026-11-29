<?php

declare(strict_types=1);

use App\Support\Format;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Dates are shown in the configured time zone – that needs the application.
pest()->extend(TestCase::class);

it('shows list dates relative to today', function (string $at, string $shown): void {
    $this->travelTo(Carbon::parse('2026-10-05 12:00'));

    expect(Format::listDate(Carbon::parse($at)))->toBe($shown);
})->with([
    'today' => ['2026-10-05 09:30', '09:30'],
    'yesterday' => ['2026-10-04 23:59', 'Gestern'],
    'this week' => ['2026-10-02 08:00', 'Freitag'],
    'older' => ['2026-09-25 08:00', '25.09.2026'],
]);

it('shows full dates in German', function (): void {
    expect(Format::fullDate(Carbon::parse('2026-08-24 15:09')))->toBe('24. August 2026, 15:09')
        ->and(Format::fullDate(null))->toBe('')
        ->and(Format::listDate(null))->toBe('');
});

it('counts with singular and plural', function (): void {
    expect(Format::count(1, 'Notiz', 'Notizen'))->toBe('1 Notiz')
        ->and(Format::count(0, 'Notiz', 'Notizen'))->toBe('0 Notizen');
});

it('formats sizes with a decimal comma', function (int $bytes, string $shown): void {
    expect(Format::bytes($bytes))->toBe($shown);
})->with([
    [500, '500 B'],
    [1536, '1,5 kB'],
    [1468006, '1,4 MB'],
    [3 * 1024 ** 3, '3,00 GB'],
]);
