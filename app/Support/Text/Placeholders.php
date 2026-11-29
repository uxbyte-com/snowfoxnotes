<?php

declare(strict_types=1);

namespace App\Support\Text;

use App\Support\Format;
use Illuminate\Support\Carbon;

/**
 * Placeholders in templates: `{{datum}}`, `{{zeit}}` … Unknown ones stay as they are.
 * The tokens are German because users type them – and they are stored in
 * templates, so they stay German in every language. What they resolve to
 * follows the current language ("24. August 2026", "August 24, 2026").
 *
 * Each one takes days on top or off: `{{iso+7}}` is a week later, `{{datum-1}}`
 * the day before – that is how a template gives its tasks a day
 * (`- [ ] Wiederholen >{{iso+7}}`).
 */
final class Placeholders
{
    /** Name (letters, joined by hyphens – `datum-kurz`), then an optional `+7` or `-14`. */
    private const PATTERN = '/\{\{\s*([a-z]+(?:-[a-z]+)*)\s*(?:([+-])\s*(\d{1,4}))?\s*\}\}/iu';

    /** @return array<string, array{description:string, resolve:\Closure(Carbon):string}> */
    public static function all(): array
    {
        return [
            'datum' => ['description' => __('24. August 2026'), 'resolve' => fn (Carbon $d) => Format::localized($d)->isoFormat(__('D. MMMM YYYY'))],
            'datum-kurz' => ['description' => __('24.08.2026'), 'resolve' => fn (Carbon $d) => Format::localized($d)->isoFormat(__('DD.MM.YYYY'))],
            'iso' => ['description' => '2026-08-24', 'resolve' => fn (Carbon $d) => $d->format('Y-m-d')],
            'zeit' => ['description' => __('15:09'), 'resolve' => fn (Carbon $d) => Format::localized($d)->isoFormat(__('HH:mm'))],
            'wochentag' => ['description' => __('Montag'), 'resolve' => fn (Carbon $d) => Format::localized($d)->isoFormat('dddd')],
            // The ISO week, as calendars in Europe count it.
            'kw' => ['description' => '35', 'resolve' => fn (Carbon $d) => (string) $d->isoWeek()],
            'monat' => ['description' => __('August'), 'resolve' => fn (Carbon $d) => Format::localized($d)->isoFormat('MMMM')],
            'jahr' => ['description' => '2026', 'resolve' => fn (Carbon $d) => $d->format('Y')],
        ];
    }

    /** `{{name}}` – for texts in Blade, where the braces themselves would be read as an echo. */
    public static function token(string $name): string
    {
        return '{{'.$name.'}}';
    }

    /** Every placeholder, comma-separated – for explanations. */
    public static function tokens(): string
    {
        return implode(', ', array_map(self::token(...), array_keys(self::all())));
    }

    public static function fill(string $text, ?Carbon $now = null): string
    {
        if (! str_contains($text, '{{')) {
            return $text;
        }
        $now ??= now();
        $all = self::all();

        return preg_replace_callback(self::PATTERN, static function (array $m) use ($all, $now) {
            $token = mb_strtolower($m[1]);
            if (! isset($all[$token])) {
                return $m[0];
            }
            $days = isset($m[3]) ? (int) $m[3] * ($m[2] === '-' ? -1 : 1) : 0;

            return ($all[$token]['resolve'])($now->copy()->addDays($days));
        }, $text) ?? $text;
    }
}
