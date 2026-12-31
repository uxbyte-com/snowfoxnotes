<?php

declare(strict_types=1);

namespace App\Livewire;

/**
 * Names of the Livewire events between components and the browser
 * (resources/js/lib/events.ts: LivewireEvent mirrors them).
 */
final class Events
{
    /** Select a list view: all, pinned, trash, media, inbox, calendar:YYYY-MM-DD, tag:NAME, folder:ID. */
    public const SELECT_VIEW = 'select-view';

    public const OPEN_NOTE = 'open-note';

    public const CREATE_NOTE = 'create-note';

    /** Folders, labels or notes changed – sidebar and list redraw. */
    public const TREE_CHANGED = 'tree-changed';

    public const NOTE_SAVED = 'note-saved';

    /**
     * Title or labels moved a note's revision from `previous` to `revision` – the
     * open editor takes it over. (Not `to`: Livewire reads that as the target component.)
     */
    public const NOTE_REVISION = 'note-revision';

    /** The text of a note changed outside the editor – a task ticked in the calendar. An open editor reloads. */
    public const NOTE_CHANGED = 'note-changed';

    /** A note went to the trash or away for good. */
    public const NOTE_REMOVED = 'note-removed';

    public const INBOX_CHANGED = 'inbox-changed';

    /** Search all notes for `query` – a keyword at a note was clicked. */
    public const SEARCH_NOTES = 'search-notes';

    public const EXPAND_FOLDER = 'expand-folder';

    /** Text recognition made progress. */
    public const PDF_TEXT_CHANGED = 'pdf-text-changed';

    /** The browser should push text recognition along. */
    public const PDF_TEXT_START = 'pdf-text-start';

    public const ASSISTANT_CHANGED_NOTE = 'assistant-changed-note';

    public const DND_DROP = 'dnd-drop';

    /** Compact layout: which pane to show (`list` or `editor`). */
    public const PANE = 'pane';

    public const DRAWER = 'drawer';

    /** An update was scheduled – the browser waits for the new version. */
    public const UPDATE_RUNNING = 'update-running';

    /** A change in a folder the person may only read was refused – the browser says why. */
    public const ACCESS_DENIED = 'access-denied';

    /** Opens who-sees-it for a top-level folder (App\Livewire\FolderSharingDialog). */
    public const OPEN_SHARING = 'open-sharing';
}
