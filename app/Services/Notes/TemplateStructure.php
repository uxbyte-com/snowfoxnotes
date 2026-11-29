<?php

declare(strict_types=1);

namespace App\Services\Notes;

/**
 * The structure of a template (App\Models\Template::$structure) as it may be
 * stored – from whatever a backup or a package hands over. Anything not in
 * that shape is dropped, nothing beyond the limits taken.
 */
final class TemplateStructure
{
    private const MAX_NOTES = 500;

    private const MAX_FOLDERS = 200;

    private const MAX_DEPTH = 10;

    /**
     * @return array{folders: list<array{path: list<string>, icon: string}>, notes: list<array{key: string, path: list<string>, title: string, markdown: string, tags: list<string>}>}|null
     */
    public static function clean(mixed $structure): ?array
    {
        if (! is_array($structure)) {
            return null;
        }
        $folders = [];
        foreach (array_slice(self::list($structure['folders'] ?? null), 0, self::MAX_FOLDERS) as $folder) {
            if (is_array($folder)) {
                $folders[] = ['path' => self::path($folder['path'] ?? null), 'icon' => mb_substr(self::text($folder['icon'] ?? null), 0, 40)];
            }
        }
        $notes = [];
        $keys = [];
        foreach (array_slice(self::list($structure['notes'] ?? null), 0, self::MAX_NOTES) as $note) {
            $key = is_array($note) ? self::text($note['key'] ?? null) : '';
            if ($key === '' || preg_match('/^[\w-]{1,64}$/', $key) !== 1 || isset($keys[$key])) {
                continue;
            }
            $keys[$key] = true;
            $notes[] = [
                'key' => $key,
                'path' => self::path($note['path'] ?? null),
                'title' => mb_substr(self::text($note['title'] ?? null), 0, 500),
                'markdown' => self::text($note['markdown'] ?? null),
                'tags' => array_values(array_filter(array_map(self::text(...), self::list($note['tags'] ?? null)), fn (string $tag): bool => $tag !== '')),
            ];
        }

        return ['folders' => $folders, 'notes' => $notes];
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    /** @return list<string> */
    private static function path(mixed $value): array
    {
        $names = array_map(fn (mixed $name): string => mb_substr(trim(str_replace('/', ' ', self::text($name))), 0, 120), self::list($value));

        return array_slice(array_values(array_filter($names, fn (string $name): bool => $name !== '')), 0, self::MAX_DEPTH);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
