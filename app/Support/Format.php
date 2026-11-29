<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Language;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Numbers and times for people, in the current language (App\Support\Locale) –
 * the same forms as resources/js/lib/i18n.ts uses in the browser.
 */
final class Format
{
    /** "14:32" today, "Gestern", the weekday within the last week, otherwise the date. */
    public static function listDate(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '';
        }
        $date = self::local($date);
        $days = (int) $date->copy()->startOfDay()->diffInDays(now()->startOfDay(), false);
        if ($days <= 0) {
            return $date->isoFormat(__('HH:mm'));
        }
        if ($days === 1) {
            return __('Gestern');
        }
        if ($days < 7) {
            return $date->isoFormat('dddd');
        }

        return $date->isoFormat(__('DD.MM.YYYY'));
    }

    /** "24. August 2026, 15:09" – in English "August 24, 2026, 3:09 PM". */
    public static function fullDate(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        return self::local($date)->isoFormat(__('D. MMMM YYYY, HH:mm'));
    }

    /** A copy in the app's time zone that speaks the current language. */
    public static function local(CarbonInterface $date): Carbon
    {
        return self::localized($date)->setTimezone(config('app.timezone'));
    }

    /** A copy that speaks the current language – for day and month names, diffForHumans; the time zone stays. */
    public static function localized(CarbonInterface $date): Carbon
    {
        return Carbon::instance($date)->settings(['locale' => app()->getLocale()]);
    }

    /**
     * "3 Notizen" – the German forms, looked up as one pair ("Notiz|Notizen" =>
     * "note|notes"): a word alone can mean something else ("Notizen" as a
     * heading is "Notes"). The same rule as count() in resources/js/lib/i18n.ts.
     */
    public static function count(int $count, string $singular, string $plural): string
    {
        $forms = explode('|', __($singular.'|'.$plural), 2);

        return self::number($count).' '.($count === 1 ? $forms[0] : $forms[1] ?? $plural);
    }

    /** "1.240" instead of 1240 – "1,240" in English. */
    public static function number(int $number): string
    {
        return Locale::current() === Language::English ? number_format($number) : number_format($number, 0, ',', '.');
    }

    /** "1,4 MB" instead of 1468006. */
    public static function bytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return self::decimal(sprintf('%.1f kB', $bytes / 1024));
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return self::decimal(sprintf('%.1f MB', $bytes / 1024 / 1024));
        }

        return self::decimal(sprintf('%.2f GB', $bytes / 1024 / 1024 / 1024));
    }

    /** The decimal point of the current language – "1,4" in German, "1.4" in English. */
    private static function decimal(string $formatted): string
    {
        return Locale::current() === Language::English ? $formatted : str_replace('.', ',', $formatted);
    }
}
