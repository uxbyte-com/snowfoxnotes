<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\BulkAction;
use App\Enums\FileKind;
use App\Enums\NoteSort;
use App\Enums\Role;
use App\Enums\SelectionKind;
use App\Livewire\Authorization\Allow;
use App\Livewire\Concerns\ManagesCalendar;
use App\Livewire\Concerns\ManagesInbox;
use App\Livewire\Concerns\ManagesTrash;
use App\Livewire\Concerns\ReportsAccessDenied;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Access\FolderAccess;
use App\Services\Files\MediaLibrary;
use App\Services\Notes\Calendar;
use App\Services\Notes\Folders;
use App\Services\Notes\FolderTree;
use App\Services\Notes\MarkdownImport;
use App\Services\Notes\Mentions;
use App\Services\Notes\NoteBatch;
use App\Services\Notes\NoteListing;
use App\Services\Notes\Notes;
use App\Services\Notes\Templates;
use App\Settings\InstanceSettings;
use App\Support\AccountPreferences;
use App\Support\Day;
use App\Support\Format;
use App\Support\Selection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Session;
use Livewire\Component;

/** Column 2: the notes of the selected view – or the media library, the inbox or the calendar. */
final class NoteList extends Component
{
    use ManagesCalendar;
    use ManagesInbox;
    use ManagesTrash;
    use ReportsAccessDenied;

    #[Reactive]
    #[Allow(Role::Reader)]
    public string $view = 'all';

    #[Reactive]
    #[Allow(Role::Reader)]
    public string $note = '';

    #[Allow(Role::Reader)]
    public string $search = '';

    /** A search normally covers the selected view only; this widens it to all notes. */
    #[Allow(Role::Reader)]
    public bool $everywhere = false;

    /** Order of the list – a device matter. */
    #[Session(key: 'notes.sort')]
    public string $sort = NoteSort::Updated->value;

    /** The view the search belongs to – switching views clears it. */
    public string $searchView = 'all';

    public function mount(): void
    {
        $this->searchView = $this->view;
    }

    public function rendering(): void
    {
        if ($this->searchView !== $this->view) {
            $this->search = '';
            $this->everywhere = false;
            $this->shown = '';
            $this->searchView = $this->view;
        }
    }

    #[On(Events::TREE_CHANGED)]
    #[On(Events::NOTE_SAVED)]
    #[On(Events::INBOX_CHANGED)]
    #[Allow(Role::Reader)]
    public function refresh(): void {}

    /** A keyword at the open note was clicked – searched for in all notes. */
    #[On(Events::SEARCH_NOTES)]
    #[Allow(Role::Reader)]
    public function searchFor(string $query): void
    {
        $this->search = $query;
        $this->everywhere = true;
    }

    #[Allow(Role::Reader)]
    public function open(string $id): void
    {
        $this->dispatch(Events::OPEN_NOTE, id: $id);
    }

    #[Allow(Role::Reader)]
    public function setSort(string $sort): void
    {
        $this->sort = (NoteSort::tryFrom($sort) ?? NoteSort::Updated)->value;
    }

    public function togglePin(Notes $notes, string $id): void
    {
        $this->withNote($id, fn (Note $note) => $notes->togglePinned($note));
    }

    public function duplicate(Notes $notes, string $id): void
    {
        $note = Note::find($id);
        if ($note !== null) {
            $copy = $notes->duplicate($note);
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::OPEN_NOTE, id: $copy->id);
        }
    }

    public function move(Notes $notes, string $id, ?string $folderId): void
    {
        $this->withNote($id, fn (Note $note) => $notes->move($note, $folderId));
    }

    public function trash(Notes $notes, string $id): void
    {
        $this->withNote($id, function (Note $note) use ($notes): void {
            $notes->trash($note);
            $this->dispatch(Events::NOTE_REMOVED, id: $note->id);
        });
    }

    /**
     * Several notes at once – from the selection mode.
     *
     * @param  list<string>  $ids
     */
    public function bulk(NoteBatch $batch, string $action, array $ids, ?string $argument = null): void
    {
        $bulkAction = BulkAction::tryFrom($action);
        if ($bulkAction === null) {
            return;
        }
        foreach ($batch->apply($bulkAction, $ids, $argument) as $removed) {
            $this->dispatch(Events::NOTE_REMOVED, id: $removed);
        }
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function fromTemplate(Templates $templates, FolderAccess $access, string $templateId): void
    {
        $template = Template::find($templateId);
        if ($template !== null) {
            // As with a blank note: a folder shared only for reading takes none – it starts at the top level.
            $folderId = $this->selection()->folderId();
            $note = $templates->use($template, $access->canWrite($folderId) ? $folderId : null);
            $this->dispatch(Events::TREE_CHANGED);
            if ($note !== null) {
                $this->dispatch(Events::OPEN_NOTE, id: $note->id);
            }
        }
    }

    /** A new folder from the plus menu – inside the selected folder. */
    public function createFolder(Folders $folders, string $name): void
    {
        $folder = $folders->create($this->selection()->folderId(), $name);
        $this->dispatch(Events::TREE_CHANGED);
        $this->dispatch(Events::SELECT_VIEW, view: Selection::folder($folder->id)->key());
    }

    /**
     * Markdown files dropped onto the list become notes in the selected folder.
     *
     * @param  array<mixed>  $files
     */
    public function importMarkdown(MarkdownImport $import, array $files): int
    {
        $count = $import->import($files, $this->selection()->folderId());
        $this->dispatch(Events::TREE_CHANGED);

        return $count;
    }

    /** An uploaded PDF becomes a document in the selected folder. */
    public function createPdf(Notes $notes, string $fileId, int $pages = 0): ?string
    {
        $file = StoredFile::query()->ofKind(FileKind::Pdf)->find($fileId);
        if ($file === null || ! $file->complete) {
            return null;
        }
        $note = $notes->createPdf($file, $this->selection()->folderId(), $pages);
        $this->dispatch(Events::TREE_CHANGED);
        $this->dispatch(Events::OPEN_NOTE, id: $note->id);

        return $note->id;
    }

    public function removeFile(MediaLibrary $media, string $id): void
    {
        $media->remove($id);
    }

    /** @return list<string> for the label menu in the browser */
    #[Renderless]
    #[Allow(Role::Reader)]
    public function labelNames(): array
    {
        return Label::names();
    }

    public function render(NoteListing $listing, MediaLibrary $media, Mentions $mentions, InstanceSettings $settings, Calendar $calendar): View
    {
        $selection = $this->selection();
        $data = [
            'selection' => $selection,
            'title' => $selection->title(),
            'templates' => Template::orderBy('name')->get(['id', 'name', 'structure'])->map(fn (Template $template): array => ['id' => $template->id, 'name' => $template->name, 'structure' => $template->isStructure()]),
            'trashDays' => $settings->trashPeriod()->value,
            // Only for expressions – the browser's data-creatable and the empty-state hint; blocks use @can.
            'canWrite' => (bool) Auth::user()?->canWrite(),
        ];

        if ($selection->is(SelectionKind::Media)) {
            $data['files'] = $media->files();
        } elseif ($selection->is(SelectionKind::Calendar)) {
            $data = [...$data, ...$this->calendar($calendar, (string) $selection->day())];
        } elseif ($selection->is(SelectionKind::Inbox)) {
            $data['mentions'] = $mentions->inbox((int) Auth::id());
            $data['aliveNotes'] = Note::whereIn('id', $data['mentions']->pluck('note_id'))->pluck('id')->flip();
        } else {
            $data['notes'] = $listing->notes($selection, $this->search, $this->everywhere, NoteSort::tryFrom($this->sort) ?? NoteSort::Updated);
            $trashedFolders = $selection->is(SelectionKind::Trash) && trim($this->search) === ''
                ? Folder::onlyTrashed()->whereNull('trashed_with')->orderByDesc('deleted_at')->get()
                : new EloquentCollection;
            $data['trashedFolders'] = $trashedFolders;
            // How many notes went to the trash with each of them – one query for all.
            $data['trashedWith'] = $trashedFolders->isEmpty() ? collect() : Note::onlyTrashed()
                ->whereIn('trashed_with_folder', $trashedFolders->modelKeys())
                ->select('trashed_with_folder', DB::raw('count(*) as n'))->groupBy('trashed_with_folder')
                ->pluck('n', 'trashed_with_folder');
            $data['folderPaths'] = $this->folderPaths();
        }

        return view('livewire.note-list', $data);
    }

    /**
     * What the calendar shows: the month grid with the chosen day below it, a
     * week or an agenda page of days, or the chosen day on its own.
     *
     * @return array<string, mixed>
     */
    private function calendar(Calendar $calendar, string $day): array
    {
        $mode = $this->calendarView();
        $today = Day::today();
        $shown = Day::valid($this->shown) ?? $day;
        $sundayFirst = AccountPreferences::sundayFirst(Auth::user()->preferences ?? []);
        $data = ['day' => $day, 'today' => $today, 'calendarView' => $mode, 'folderPaths' => $this->folderPaths(), 'calendarRange' => null];

        if ($mode === 'week' || $mode === 'agenda') {
            $from = $mode === 'week'
                ? Day::carbon($shown)->startOfWeek($sundayFirst ? Carbon::SUNDAY : Carbon::MONDAY)
                : Day::carbon($shown);
            $to = $from->copy()->addDays($mode === 'week' ? 6 : self::AGENDA_DAYS - 1);
            $days = $calendar->days($from->format('Y-m-d'), $to->format('Y-m-d'));
            // The agenda leaves out the empty days – the week shows all seven.
            if ($mode === 'agenda') {
                $days = array_values(array_filter($days, fn (array $entry): bool => $entry['notes']->isNotEmpty() || $entry['tasks'] !== []));
            }
            $range = Day::short($from->format('Y-m-d')).' – '.Day::short($to->format('Y-m-d'));
            $covers = $from->format('Y-m-d') <= $today && $today <= $to->format('Y-m-d');

            return [...$data,
                // The week counts by its Monday, also where it starts on Sunday.
                'calendarTitle' => $mode === 'week' ? __('KW :number', ['number' => $from->copy()->addDay()->isoWeek]) : $range,
                'calendarRange' => $mode === 'week' ? $range : null,
                'days' => $days,
                'overdue' => $covers ? $calendar->overdue() : [],
            ];
        }

        $data = [...$data,
            'calendarTitle' => Day::long($day),
            'dayNotes' => $calendar->notesOn($day),
            'dayTasks' => $calendar->tasksOn($day),
            'overdue' => $day === $today ? $calendar->overdue() : [],
        ];
        if ($mode === 'day') {
            return $data;
        }

        $first = Day::carbon(substr($shown, 0, 7).'-01');
        $weekday = $first->copy()->startOfWeek($sundayFirst ? Carbon::SUNDAY : Carbon::MONDAY);
        $weekdays = [];
        for ($i = 0; $i < 7; $i++) {
            $weekdays[] = Format::localized($weekday->copy()->addDays($i))->isoFormat('dd');
        }

        return [...$data,
            'calendarTitle' => Format::localized($first)->isoFormat('MMMM YYYY'),
            'weekdays' => $weekdays,
            'weeks' => $calendar->weeks($first->format('Y-m'), $sundayFirst),
        ];
    }

    private function selection(): Selection
    {
        return Selection::parse($this->view);
    }

    /** @param  callable(Note): mixed  $change */
    private function withNote(string $id, callable $change): void
    {
        $note = Note::find($id);
        if ($note !== null) {
            $change($note);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    /**
     * Path per folder ("Arbeit › Projekte") with the colour of its top-level folder.
     *
     * @return array<string, array{label:string, color:string}>
     */
    private function folderPaths(): array
    {
        $tree = FolderTree::loadWithTrashed();
        $paths = [];
        foreach ($tree->all() as $folder) {
            $paths[$folder->id] = [
                'label' => $tree->path($folder->id),
                'color' => ($tree->root($folder->id) ?? $folder)->colorValue(),
            ];
        }

        return $paths;
    }
}
