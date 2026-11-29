<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The colours the app icon comes in. resources/data/app-icons.json is the
 * only list – the settings in the browser read it too; each colour has a
 * manifest and a PNG set under public/. (resources/data ships with a release,
 * resources/js does not.)
 *
 * Every address of an icon carries the stamp of its drawing (`?v=`), written
 * by scripts/build-icons.mjs – a changed icon is then fetched anew instead of
 * coming from the browser's cache.
 */
final class AppIcons
{
    public const DEFAULT = 'blue';

    /** @var array<string, string>|null id => stamp */
    private static ?array $versions = null;

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::versions());
    }

    /** @return array<string, string> id => stamp, in the order of the list */
    public static function versions(): array
    {
        if (self::$versions === null) {
            /** @var list<array{id: string, v: string}> $icons */
            $icons = json_decode((string) file_get_contents(resource_path('data/app-icons.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$versions = array_column($icons, 'v', 'id');
        }

        return self::$versions;
    }

    /** A file under public/ that shows the icon of this colour, with its stamp. */
    public static function asset(string $file, string $id = self::DEFAULT): string
    {
        return asset($file).'?v='.self::versions()[$id];
    }

    /** The web manifest of this colour, with its stamp. */
    public static function manifest(string $id = self::DEFAULT): string
    {
        return url("manifest-{$id}.webmanifest").'?v='.self::versions()[$id];
    }

    public static function exists(string $id): bool
    {
        return in_array($id, self::ids(), true);
    }
}
