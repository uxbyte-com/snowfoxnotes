<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Import\EvernoteReader;
use App\Services\Import\ImportReader;
use App\Services\Import\NotionReader;
use App\Services\Import\ObsidianReader;

/** The apps whose exports App\Services\Import\Importer reads. Product names – not translated. */
enum ImportSource: string
{
    case Obsidian = 'obsidian';
    case Notion = 'notion';
    case Evernote = 'evernote';

    public function label(): string
    {
        return match ($this) {
            self::Obsidian => 'Obsidian',
            self::Notion => 'Notion',
            self::Evernote => 'Evernote',
        };
    }

    /** @return class-string<ImportReader> */
    public function reader(): string
    {
        return match ($this) {
            self::Obsidian => ObsidianReader::class,
            self::Notion => NotionReader::class,
            self::Evernote => EvernoteReader::class,
        };
    }
}
