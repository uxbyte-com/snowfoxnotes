<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The shapes App\Services\Export\AppExport writes the collection in, so other
 * apps can read it.
 */
enum ExportFormat: string
{
    /** A folder of Markdown files – Obsidian, Notion, Joplin, Logseq, Bear … */
    case Markdown = 'markdown';

    /** ENEX files, one per folder – Evernote, Apple Notes, Joplin … */
    case Evernote = 'evernote';

    public function fileName(): string
    {
        return 'snowfox-notes-'.$this->value.'-'.now()->format('Y-m-d').'.zip';
    }
}
