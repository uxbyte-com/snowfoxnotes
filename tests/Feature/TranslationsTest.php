<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * German is the source language: every text is written in German and is its
 * own key in lang/en.json. These tests keep the dictionary complete and tidy –
 * a text without an English version would show up German on an English page.
 *
 * Two kinds of keys are more than a text:
 * - pairs for counts, "Notiz|Notizen" (Format::count, trans_choice) – a word
 *   alone can mean something else ("Notizen" as a heading is "Notes");
 * - words with a context, "Lesen [Zugriff]", where German uses one word for
 *   two things English tells apart. lang/de.json turns them back into German.
 */

/** @return array<string, string> */
function dictionary(string $language): array
{
    return json_decode((string) file_get_contents(lang_path($language.'.json')), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The texts the code passes as literals: __(), trans_choice(), @lang() and
 * the German forms of Format::count() as their pair key.
 *
 * @return array<string, list<string>> text => files using it
 */
function textsInCode(): array
{
    $literal = "'((?:[^'\\\\]|\\\\.)*)'";
    // As PHP reads a single-quoted string: only \' and \\ are escapes.
    $unescape = fn (string $text): string => strtr($text, ['\\\\' => '\\', "\\'" => "'"]);
    $texts = [];
    foreach (Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php') as $file) {
        $path = str_replace('\\', '/', substr((string) $file->getRealPath(), strlen(base_path()) + 1));
        $code = $file->getContents();
        preg_match_all('/(?:\b__|\btrans_choice|@lang)\(\s*'.$literal.'/', $code, $matches);
        foreach ($matches[1] as $text) {
            $texts[$unescape($text)][] = $path;
        }
        preg_match_all('/Format::count\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*?,\s*'.$literal.',\s*'.$literal.'\)/', $code, $pairs, PREG_SET_ORDER);
        foreach ($pairs as $pair) {
            $texts[$unescape($pair[1]).'|'.$unescape($pair[2])][] = $path;
        }
    }

    return $texts;
}

/** @return list<string> */
function placeholdersOf(string $text): array
{
    preg_match_all('/:([a-zA-Z]\w*)/', $text, $matches);
    $names = $matches[1];
    sort($names);

    return $names;
}

const CONTEXT = '/ \[[^\]]+\]$/';

it('has an English text for every text the server shows', function (): void {
    $missing = array_diff_key(textsInCode(), dictionary('en'));

    expect(array_map(fn (array $files): string => $files[0], $missing))->toBe([]);
});

it('keeps the placeholders of every text, and both forms of every pair', function (): void {
    $broken = array_filter(dictionary('en'), fn (string $english, string $german): bool => placeholdersOf($german) !== placeholdersOf($english)
        || substr_count($german, '|') !== substr_count($english, '|'), ARRAY_FILTER_USE_BOTH);

    expect($broken)->toBe([]);
});

it('carries no translations nobody uses any more', function (): void {
    expect(array_keys(array_diff_key(dictionary('en'), textsInCode())))->toBe([]);
});

it('turns every word with a context back into plain German – and nothing else', function (): void {
    $withContext = array_values(array_filter(array_keys(textsInCode()), fn (string $text): bool => preg_match(CONTEXT, $text) === 1));
    $german = dictionary('de');

    expect(array_keys($german))->toEqualCanonicalizing($withContext);
    foreach ($german as $key => $text) {
        expect($text)->toBe(preg_replace(CONTEXT, '', $key));
    }
});
