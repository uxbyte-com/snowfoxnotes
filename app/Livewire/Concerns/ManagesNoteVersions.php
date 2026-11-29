<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\EditorDialog;
use App\Enums\Role;
use App\Livewire\Authorization\Allow;
use App\Livewire\Events;
use App\Models\NoteVersion;
use App\Services\Notes\Notes;

/**
 * The editor's version history: the dialog, bringing a state back, clearing.
 * Part of NoteEditor – uses its `$note`, `$title`, `$stamp`, `$dialog` and `editable()`.
 */
trait ManagesNoteVersions
{
    #[Allow(Role::Reader)]
    public function openVersions(): void
    {
        $this->dialog = EditorDialog::Versions->value;
    }

    #[Allow(Role::Reader)]
    public function closeDialog(): void
    {
        $this->dialog = null;
    }

    public function restoreVersion(Notes $notes, int $id): void
    {
        $note = $this->editable();
        $version = NoteVersion::where('note_id', $this->note)->find($id);
        if ($note !== null && $version !== null) {
            $notes->restoreVersion($note, $version);
            $this->title = $note->title;
            $this->stamp++;
            $this->dialog = null;
            $this->dispatch(Events::NOTE_SAVED, id: $note->id);
        }
    }

    public function clearVersions(Notes $notes): void
    {
        $note = $this->current();
        if ($note !== null) {
            $notes->clearVersions($note);
        }
    }
}
