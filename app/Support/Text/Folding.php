<?php

declare(strict_types=1);

namespace App\Support\Text;

use Normalizer;

/**
 * Comparing text without regard to case and accents: "Möhre" equals "mohre",
 * "Straße" equals "strasse". Search and highlighting share these rules so a
 * found note also shows where it matched.
 */
final class Folding
{
    public static function fold(string $text): string
    {
        $text = mb_strtolower($text);
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
            $text = preg_replace('/\p{Mn}/u', '', $text) ?? $text;
        }

        return strtr($text, ['ß' => 'ss']);
    }
}
