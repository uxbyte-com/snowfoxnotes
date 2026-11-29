<?php

declare(strict_types=1);

namespace App\Support\Text;

/** Splitting user input into words – letters, digits and underscores; everything else separates. */
final class Words
{
    /** @return list<string> */
    public static function of(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}_]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
