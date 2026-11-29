<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The languages the interface speaks. German is the source: texts are written
 * in German in the code and looked up in lang/en.json (resources/js/lang/en.json
 * for the browser) – a text missing there simply stays German.
 */
enum Language: string
{
    case German = 'de';
    case English = 'en';

    /** In its own language – so everyone finds theirs. */
    public function label(): string
    {
        return match ($this) {
            self::German => 'Deutsch',
            self::English => 'English',
        };
    }

    /** For dates and numbers (Intl, Carbon). */
    public function tag(): string
    {
        return match ($this) {
            self::German => 'de-DE',
            self::English => 'en-US',
        };
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(fn (self $language): string => $language->value, self::cases());
    }
}
