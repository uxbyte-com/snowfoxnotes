<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Colours and icons for folders – the same as in the old app and resources/js/lib/colors.ts.
 */
final class Palette
{
    public const DEFAULT_COLOR = 'blue';

    public const DEFAULT_ICON = 'folder';

    /** iOS-style system colours for top-level folders. */
    public const FOLDER_COLORS = [
        'blue' => ['label' => 'Blau', 'value' => '#007AFF'],
        'indigo' => ['label' => 'Indigo', 'value' => '#5E5CE6'],
        'purple' => ['label' => 'Violett', 'value' => '#AF52DE'],
        'pink' => ['label' => 'Pink', 'value' => '#FF2D55'],
        'red' => ['label' => 'Rot', 'value' => '#FF3B30'],
        'orange' => ['label' => 'Orange', 'value' => '#FF9500'],
        'yellow' => ['label' => 'Gelb', 'value' => '#FFB100'],
        'green' => ['label' => 'Grün', 'value' => '#34C759'],
        'teal' => ['label' => 'Türkis', 'value' => '#30B0C7'],
        'gray' => ['label' => 'Grau', 'value' => '#8E8E93'],
    ];

    /**
     * Icons a folder row can show instead of the folder. Deliberately few:
     * the row should stay recognisable at a glance.
     */
    public const FOLDER_ICONS = [
        'folder' => 'Ordner',
        'note' => 'Notiz',
        'notes' => 'Liste',
        'pin' => 'Nadel',
        'tag' => 'Schild',
        'sparkles' => 'Funken',
        'person' => 'Person',
        'clock' => 'Uhr',
        'template' => 'Vorlage',
        'image' => 'Bild',
        'code' => 'Code',
        'database' => 'Daten',
    ];

    public static function color(?string $id): string
    {
        $color = is_string($id) && isset(self::FOLDER_COLORS[$id]) ? self::FOLDER_COLORS[$id] : self::FOLDER_COLORS[self::DEFAULT_COLOR];

        return $color['value'];
    }

    public static function isColor(?string $id): bool
    {
        return is_string($id) && isset(self::FOLDER_COLORS[$id]);
    }

    public static function icon(?string $id): string
    {
        return is_string($id) && isset(self::FOLDER_ICONS[$id]) ? $id : self::DEFAULT_ICON;
    }
}
