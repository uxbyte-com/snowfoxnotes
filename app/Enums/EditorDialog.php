<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The dialogs the server renders over the editor (NoteEditor::$dialog).
 * The link, diagram and attachment dialogs are opened in the browser.
 */
enum EditorDialog: string
{
    case Versions = 'versions';
}
