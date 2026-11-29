<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\Role;
use App\Livewire\Authorization\Allow;
use App\Livewire\Events;
use App\Services\Notes\Mentions;
use Illuminate\Support\Facades\Auth;

/**
 * The inbox in the list: where someone was called into a note. Every account
 * keeps its own – readers too. Part of NoteList.
 */
trait ManagesInbox
{
    #[Allow(Role::Reader)]
    public function openMention(Mentions $mentions, string $id): void
    {
        $mention = $mentions->open((int) Auth::id(), $id);
        if ($mention !== null) {
            $this->dispatch(Events::INBOX_CHANGED);
            $this->dispatch(Events::OPEN_NOTE, id: $mention->note_id);
        }
    }

    #[Allow(Role::Reader)]
    public function markSeen(Mentions $mentions, string $id, bool $seen = true): void
    {
        $mentions->markSeen((int) Auth::id(), $id, $seen);
        $this->dispatch(Events::INBOX_CHANGED);
    }

    #[Allow(Role::Reader)]
    public function markAllSeen(Mentions $mentions): void
    {
        $mentions->markAllSeen((int) Auth::id());
        $this->dispatch(Events::INBOX_CHANGED);
    }

    #[Allow(Role::Reader)]
    public function removeMention(Mentions $mentions, string $id): void
    {
        $mentions->remove((int) Auth::id(), $id);
        $this->dispatch(Events::INBOX_CHANGED);
    }
}
