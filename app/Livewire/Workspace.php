<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\DragKind;
use App\Enums\DropEdge;
use App\Enums\Role;
use App\Enums\SelectionKind;
use App\Livewire\Authorization\Allow;
use App\Livewire\Concerns\ReportsAccessDenied;
use App\Models\Folder;
use App\Models\Note;
use App\Services\Access\FolderAccess;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Notes;
use App\Services\Update\UpdateCheck;
use App\Support\AccountPreferences;
use App\Support\DropZone;
use App\Support\Selection;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The three columns: sidebar, list, editor.
 *
 * What all three need to know lives here – which view is selected and which
 * note is open. Both are in the address so the browser's Back button (and the
 * swipe on phones) works as expected.
 */
#[Layout('layouts.app')]
#[Title('Snowfox Notes')]
final class Workspace extends Component
{
    use ReportsAccessDenied;

    // Always in the address, "all" too: without it a reload would open the start view instead (mount).
    #[Url(as: 'ansicht', history: true)]
    #[Allow(Role::Reader)]
    public string $view = 'all';

    #[Url(as: 'notiz', except: '', history: true)]
    #[Allow(Role::Reader)]
    public string $note = '';

    public function mount(Housekeeping $housekeeping, UpdateCheck $updates): void
    {
        // At most once an hour: purge the trash after the shared period.
        $housekeeping->maybePurgeTrash();
        // At most once a day, after the response: is there a newer version? Only admins can install it.
        if (Auth::user()?->isAdmin()) {
            $updates->maybeCheck();
        }

        // An address without view and note opens where the person likes to start.
        if (! request()->query->has('ansicht') && ! request()->query->has('notiz')) {
            $this->view = AccountPreferences::startView($this->preferences());
        }
        if (! Selection::parse($this->view)->exists()) {
            $this->view = 'all';
        }
        if ($this->note !== '' && ! Note::withTrashed()->whereKey($this->note)->exists()) {
            $this->note = '';
        }
    }

    #[On(Events::SELECT_VIEW)]
    #[Allow(Role::Reader)]
    public function selectView(string $view): void
    {
        $selection = Selection::parse($view);
        // Another day in the calendar: the open note stays open.
        $sameCalendar = $selection->is(SelectionKind::Calendar) && Selection::parse($this->view)->is(SelectionKind::Calendar);
        $this->view = $selection->key();
        if (! $sameCalendar) {
            $this->note = '';
            $this->dispatch(Events::PANE, show: 'list');
        }
    }

    /** Opens a note – from the list, a link, the inbox or a shortcut. */
    #[On(Events::OPEN_NOTE)]
    #[Allow(Role::Reader)]
    public function openNote(string $id, ?string $view = null): void
    {
        if (! Note::withTrashed()->whereKey($id)->exists()) {
            return;
        }
        if ($view !== null) {
            $this->view = Selection::parse($view)->key();
        } elseif (Selection::parse($this->view)->is(SelectionKind::Templates)) {
            // The gallery has no editor beside it – the note opens among all notes.
            $this->view = 'all';
        }
        $this->note = $id;
        $this->dispatch(Events::PANE, show: 'editor');
    }

    /** A new note in the selected folder (or with the selected label, or on the day chosen in the calendar). */
    #[On(Events::CREATE_NOTE)]
    public function createNote(Notes $notes, ?string $folderId = null): void
    {
        $selection = Selection::parse($this->view);
        $tag = $selection->tag();
        // Outside a folder, new notes go where the person chose (Einstellungen → Notizen und Start).
        $target = $folderId ?? $selection->folderId() ?? AccountPreferences::defaultFolder($this->preferences());
        // A folder shared only for reading takes no new notes – then the note starts at the top level.
        if (! app(FolderAccess::class)->canWrite($target)) {
            $target = null;
        }
        // A folder's own "new note" (its menu) is meant for the folder, not for the calendar's day.
        $note = $notes->create($target, tags: $tag !== null ? [$tag] : [], date: $folderId === null ? $selection->day() : null);
        if ($folderId !== null && $selection->folderId() !== $folderId) {
            $this->view = Selection::folder($folderId)->key();
        }
        $this->dispatch(Events::TREE_CHANGED);
        $this->openNote($note->id);
    }

    #[On(Events::NOTE_REMOVED)]
    #[Allow(Role::Reader)]
    public function noteRemoved(string $id): void
    {
        if ($this->note === $id) {
            $this->note = '';
            $this->dispatch(Events::PANE, show: 'list');
        }
    }

    #[On(Events::TREE_CHANGED)]
    #[Allow(Role::Reader)]
    public function treeChanged(): void
    {
        // The selected view may have gone (folder in the trash).
        if (! Selection::parse($this->view)->exists()) {
            $this->view = 'all';
        }
    }

    /** Something was dragged and dropped – see resources/js/ui/dragdrop.ts. */
    #[On(Events::DND_DROP)]
    public function drop(Notes $notes, Folders $folders, string $kind, string $id, string $zone, string $edge = 'into'): void
    {
        $target = DropZone::parse($zone);
        DragKind::tryFrom($kind) === DragKind::Note
            ? $this->dropNote($notes, $id, $target)
            : $this->dropFolder($folders, $id, $target, DropEdge::tryFrom($edge) ?? DropEdge::Into);
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function render(): View
    {
        return view('livewire.workspace');
    }

    private function dropNote(Notes $notes, string $id, DropZone $zone): void
    {
        $note = Note::withTrashed()->find($id);
        if ($note === null) {
            return;
        }
        if ($zone->isTrash()) {
            if (! $note->trashed()) {
                $notes->trash($note);
                $this->noteRemoved($id);
            }
        } elseif ($zone->isTopLevelNotes()) {
            $notes->move($note, null);
        } elseif (($folderId = $zone->folderId()) !== null) {
            $notes->move($note, $folderId);
        }
    }

    private function dropFolder(Folders $folders, string $id, DropZone $zone, DropEdge $edge): void
    {
        $folder = Folder::find($id);
        if ($folder === null) {
            return;
        }
        if ($zone->isTopLevelFolders()) {
            $folders->move($folder, null);

            return;
        }
        $target = Folder::find($zone->folderId());
        if ($target === null) {
            return;
        }
        if ($edge === DropEdge::Into) {
            $folders->move($folder, $target->id);
            $this->dispatch(Events::EXPAND_FOLDER, id: $target->id);

            return;
        }
        $siblings = Folder::where('parent_id', $target->parent_id)->where('id', '!=', $folder->id)->ordered()->pluck('id')->all();
        $index = (int) array_search($target->id, $siblings, true);
        $folders->move($folder, $target->parent_id, $edge === DropEdge::Before ? $index : $index + 1);
    }

    /** @return array<string, mixed> what the signed-in person chose (App\Support\AccountPreferences) */
    private function preferences(): array
    {
        return Auth::user()->preferences ?? [];
    }
}
