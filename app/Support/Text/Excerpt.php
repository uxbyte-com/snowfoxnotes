<?php

declare(strict_types=1);

namespace App\Support\Text;

/** A short piece of a text around the first place where a search term occurs. */
final class Excerpt
{
    private const LEAD = 40;

    public static function around(string $markdown, string $term, int $width = 140): string
    {
        $text = Markdown::plainText($markdown, PHP_INT_MAX);
        $position = self::firstMatch($text, $term);
        if ($position === null) {
            return mb_substr($text, 0, $width);
        }
        $start = max(0, $position - self::LEAD);

        return ($start > 0 ? '…' : '').mb_substr($text, $start, $width).(mb_strlen($text) > $start + $width ? '…' : '');
    }

    /** Whether any word of the term occurs in the plain text of the Markdown (case-insensitive). */
    public static function contains(string $markdown, string $term): bool
    {
        return self::firstMatch(Markdown::plainText($markdown, PHP_INT_MAX), $term) !== null;
    }

    private static function firstMatch(string $text, string $term): ?int
    {
        foreach (Words::of($term) as $word) {
            $position = mb_stripos($text, $word);
            if ($position !== false) {
                return $position;
            }
        }

        return null;
    }
}
