<?php

declare(strict_types=1);

namespace App\Enums;

/** What the middle column shows. */
enum SelectionKind: string
{
    case All = 'all';
    case Pinned = 'pinned';
    case Trash = 'trash';
    case Media = 'media';
    case Inbox = 'inbox';
    case Calendar = 'calendar';
    /** The template gallery – it takes list and editor column together. */
    case Templates = 'templates';
    case Tag = 'tag';
    case Folder = 'folder';

    /** Kinds that carry a value: `tag:NAME`, `folder:ID`. The calendar's day may be left out – then it is today. */
    public function hasValue(): bool
    {
        return $this === self::Tag || $this === self::Folder;
    }

    /** Media library, inbox, calendar and gallery show something other than a list of notes. */
    public function listsNotes(): bool
    {
        return ! in_array($this, [self::Media, self::Inbox, self::Calendar, self::Templates], true);
    }

    /** Heading of the list for kinds without a value (UI text). */
    public function title(): string
    {
        return match ($this) {
            self::Pinned => __('Angeheftet'),
            self::Trash => __('Papierkorb'),
            self::Media => __('Mediathek'),
            self::Inbox => __('Posteingang'),
            self::Calendar => __('Kalender'),
            self::Templates => __('Vorlagen'),
            self::Folder => __('Ordner [eins]'),
            self::Tag, self::All => __('Alle Notizen'),
        };
    }
}
