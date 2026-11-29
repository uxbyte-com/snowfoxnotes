<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A calendar day as `Y-m-d` – the date of a note, the day of a task. No time
 * and no time zone: the 4th of November is the 4th everywhere.
 */
final class Day
{
    /** `Y-m-d` when the value is a real day, otherwise null. */
    public static function valid(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) && $year >= 1000 ? $value : null;
    }

    /** Today in the app's time zone. */
    public static function today(): string
    {
        return now(config('app.timezone'))->format('Y-m-d');
    }

    /** Midnight of the day, in the app's time zone. */
    public static function carbon(string $day): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $day, config('app.timezone')) ?: now()->startOfDay();
    }

    /** "Mittwoch, 4. November 2026" – in English "Wednesday, November 4, 2026". */
    public static function long(string $day): string
    {
        return Format::localized(self::carbon($day))->isoFormat(__('dddd, D. MMMM YYYY'));
    }

    /** "Mittwoch, 4. November" – in English "Wednesday, November 4"; the year only when it is not this one. */
    public static function weekdayAndDate(string $day): string
    {
        $date = Format::localized(self::carbon($day));

        return $date->year === now()->year ? $date->isoFormat(__('dddd, D. MMMM')) : self::long($day);
    }

    /** "4. Nov." – in English "Nov 4". */
    public static function short(string $day): string
    {
        $date = Format::localized(self::carbon($day));

        return $date->year === now()->year ? $date->isoFormat(__('D. MMM')) : $date->isoFormat(__('DD.MM.YYYY'));
    }
}
