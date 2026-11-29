<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * Markdown helpers for the server.
 *
 * Turning Markdown into HTML for editing happens in the browser (TipTap needs
 * the DOM there anyway). The server only needs Markdown as plain text: for the
 * list preview, the search and the inbox excerpts – and the ids it references.
 */
final class Markdown
{
    /** Short preview without Markdown syntax – the same rules as lib/markdown/plain-text.ts. */
    public static function plainText(string $markdown, int $max = 160): string
    {
        $text = $markdown;
        $replacements = [
            '/```[\s\S]*?```/u' => ' ',
            '/\[\[[^\]|]+\|([^\]]*)\]\]/u' => '$1',
            '/\[\[([^\]]+)\]\]/u' => '$1',
            '/!\[[^\]]*\]\([^)]*\)/u' => ' ',
            '/\[([^\]]*)\]\([^)]*\)/u' => '$1',
            '/^\s{0,3}#{1,6}\s+/mu' => '',
            '/^\s{0,3}(?:>\s*)+\[!\w+\][+-]?[^\S\n]*/mu' => '',
            '/^\s{0,3}>\s?/mu' => '',
            '/^\s*[-*+]\s+\[[ xX]\]\s*/mu' => '',
            '/^\s*[-*+]\s+/mu' => '',
            '/^\s*\d+\.\s+/mu' => '',
            '/^\s*(---|\*\*\*|___)\s*$/mu' => ' ',
            // Tables: the separator row goes.
            '/^\s*\|?[\s:|-]*-{2,}[\s:|-]*\|?\s*$/mu' => ' ',
        ];
        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }
        // Table rows: cells joined with middle dots instead of pipes.
        $text = preg_replace_callback('/^\s*\|(.+)\|\s*$/mu', static function (array $m): string {
            $cells = array_filter(array_map('trim', explode('|', $m[1])), static fn ($c) => $c !== '');

            return implode(' · ', $cells);
        }, $text) ?? $text;
        $text = preg_replace('/[*_~`=]{1,3}/u', '', $text) ?? $text;
        $text = preg_replace('/<\/?[^>]+>/u', '', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)).'…' : $text;
    }

    /**
     * Without the hidden part of every block to reveal – a collapsed callout
     * (`> [!spoiler]- Title`) and the quoted lines below it – for the list
     * preview, which would otherwise give the first answer away. Search and
     * the assistant keep reading all of it.
     */
    public static function covered(string $markdown): string
    {
        return preg_replace('/^( {0,3}>[^\S\n]*\[!\w+\]-[^\n]*)(?:\n {0,3}>[^\n]*)*/mu', '$1', $markdown) ?? $markdown;
    }

    /**
     * Blocks to reveal as a quote under a bold title – for places that cannot
     * fold anything away: print and Evernote. The title is a paragraph of its
     * own, or the answer would run on in its line.
     */
    public static function spoilersAsQuotes(string $markdown): string
    {
        return preg_replace_callback(
            '/^((?: {0,3}>[^\S\n]*)+)\[!(\w+)\][+-]?[^\S\n]*(.*)$/mu',
            fn (array $m): string => $m[1].'**'.(trim($m[3]) !== '' ? trim($m[3]) : mb_convert_case($m[2], MB_CASE_TITLE)).'**'."\n".rtrim($m[1]),
            $markdown,
        ) ?? $markdown;
    }

    public static function wordCount(string $markdown): int
    {
        $plain = self::plainText($markdown, PHP_INT_MAX);

        return $plain === '' ? 0 : count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Ids of images embedded as `![…](bild:ID)`.
     *
     * @return list<string>
     */
    public static function imageIds(string $markdown): array
    {
        preg_match_all('/!\[[^\]]*\]\(bild:([\w-]+)\)/', $markdown, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Ids of attachments linked as `[…](datei:ID)`.
     *
     * @return list<string>
     */
    public static function attachmentIds(string $markdown): array
    {
        preg_match_all('/(?<!!)\[[^\]]*\]\(datei:([\w-]+)\)/', $markdown, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * Ids of every file the text embeds or links – images and attachments.
     *
     * @return list<string>
     */
    public static function fileIds(string $markdown): array
    {
        return [...self::imageIds($markdown), ...self::attachmentIds($markdown)];
    }
}
