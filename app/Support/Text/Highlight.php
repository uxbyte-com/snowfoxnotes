<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * Marking matches – without regard to case and accents (see Folding).
 *
 * A folded copy is compared; for every folded character it records which
 * original character it came from. That way the positions fit the original
 * text again afterwards, even when "Möhre" was found via "mohre".
 */
final class Highlight
{
    /** @return array{0:string, 1:list<int>} folded text and the original index of each folded character */
    private static function flatten(string $text): array
    {
        $flat = '';
        $origin = [];
        foreach (mb_str_split($text) as $index => $char) {
            foreach (mb_str_split(Folding::fold($char)) as $part) {
                $flat .= $part;
                $origin[] = $index;
            }
        }

        return [$flat, $origin];
    }

    /** @return list<array{0:int,1:int}> start (inclusive) and end (exclusive) in characters */
    public static function matches(string $text, string $term, int $limit = 200): array
    {
        [$needle] = self::flatten(trim($term));
        if ($needle === '') {
            return [];
        }
        [$flat, $origin] = self::flatten($text);
        $length = mb_strlen($needle);
        $found = [];
        $from = mb_strpos($flat, $needle);
        while ($from !== false && count($found) < $limit) {
            $found[] = [$origin[$from], $origin[$from + $length - 1] + 1];
            $from = mb_strpos($flat, $needle, $from + $length);
        }

        return $found;
    }

    /** The text as HTML with `<mark class="match">` around every match. */
    public static function html(string $text, string $term): string
    {
        $matches = self::matches($text, $term);
        if ($matches === []) {
            return e($text);
        }
        $out = '';
        $pos = 0;
        foreach ($matches as [$start, $end]) {
            if ($start < $pos) {
                continue;
            }
            $out .= e(mb_substr($text, $pos, $start - $pos));
            $out .= '<mark class="match">'.e(mb_substr($text, $start, $end - $start)).'</mark>';
            $pos = $end;
        }

        return $out.e(mb_substr($text, $pos));
    }

    /**
     * Excerpt around the first match. Without it the list would keep showing
     * the start of the note – and the match would stay invisible.
     */
    public static function snippet(string $text, string $term, int $length = 120): string
    {
        $matches = self::matches($text, $term);
        if ($matches === []) {
            return e(mb_substr($text, 0, $length));
        }
        $run = min(30, intdiv($length, 3));
        $from = max(0, $matches[0][0] - $run);
        // Do not start mid-word when a space is within reach.
        if ($from > 0) {
            $gap = mb_strpos($text, ' ', $from);
            if ($gap !== false && $gap < $from + 12) {
                $from = $gap + 1;
            }
        }
        $to = min(mb_strlen($text), $from + $length);
        $piece = mb_substr($text, $from, $to - $from);

        return ($from > 0 ? '…' : '').self::html($piece, $term).($to < mb_strlen($text) ? '…' : '');
    }
}
