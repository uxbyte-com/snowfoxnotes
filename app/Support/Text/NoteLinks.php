<?php

declare(strict_types=1);

namespace App\Support\Text;

/**
 * Links between notes: `[[id|label]]`.
 *
 * The id is what counts, so renaming the target does not break the link; the
 * label is display only and is brought up to the current title on opening.
 * Pure text functions – looking up titles is the caller's job (Notes).
 */
final class NoteLinks
{
    public const PATTERN = '/\[\[([^\]|]+)(?:\|([^\]]*))?\]\]/u';

    public static function format(string $noteId, string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\[\]|]/u', ' ', $label) ?? '') ?? '');

        return '[['.$noteId.'|'.($label !== '' ? $label : 'Notiz').']]';
    }

    /**
     * Ids of all link targets.
     *
     * @return list<string>
     */
    public static function targets(string $markdown): array
    {
        if (! str_contains($markdown, '[[')) {
            return [];
        }
        preg_match_all(self::PATTERN, $markdown, $m, PREG_SET_ORDER);
        $ids = [];
        foreach ($m as $match) {
            if (isset($match[2])) {
                $ids[] = $match[1];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Brings labels up to the current titles and reports targets that are gone.
     *
     * @param  array<string, string>  $titles  current title per existing target id
     * @return array{markdown:string, missing:list<string>}
     */
    public static function refresh(string $markdown, array $titles): array
    {
        $ids = self::targets($markdown);
        if ($ids === []) {
            return ['markdown' => $markdown, 'missing' => []];
        }
        $missing = array_values(array_diff($ids, array_keys($titles)));
        $markdown = preg_replace_callback(self::PATTERN, static function (array $m) use ($titles): string {
            if (! isset($m[2])) {
                return $m[0];
            }
            $current = trim($titles[$m[1]] ?? '');

            return $current === '' ? $m[0] : self::format($m[1], $current);
        }, $markdown) ?? $markdown;

        return ['markdown' => $markdown, 'missing' => $missing];
    }
}
