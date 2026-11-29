<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Livewire\Events;
use App\Models\Folder;
use App\Models\Note;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Notes;

/**
 * The trash in the list: bringing notes and folders back, deleting them for
 * good, emptying it all. Part of NoteList.
 */
trait ManagesTrash
{
    public function restore(Notes $notes, string $id): void
    {
        $note = Note::onlyTrashed()->find($id);
        if ($note !== null) {
            $notes->restore($note);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    public function destroy(Notes $notes, string $id): void
    {
        // Only from the trash: a stale view (restored on another device meanwhile) must not delete a live note for good.
        $note = Note::onlyTrashed()->find($id);
        if ($note !== null) {
            $notes->deleteForever($note);
            $this->dispatch(Events::NOTE_REMOVED, id: $id);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    public function emptyTrash(Housekeeping $housekeeping): void
    {
        $housekeeping->emptyTrash();
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function restoreFolder(Folders $folders, string $id): void
    {
        $folder = Folder::onlyTrashed()->find($id);
        if ($folder !== null) {
            $folders->restore($folder);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    public function destroyFolder(Folders $folders, string $id): void
    {
        $folder = Folder::onlyTrashed()->find($id);
        if ($folder !== null) {
            $folders->deleteForever($folder);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }
}
