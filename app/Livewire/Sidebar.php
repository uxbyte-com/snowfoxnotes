<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\Role;
use App\Enums\SelectionKind;
use App\Livewire\Authorization\Allow;
use App\Livewire\Concerns\ReportsAccessDenied;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Mention;
use App\Models\Note;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Access\FolderSharing;
use App\Services\Notes\Folders;
use App\Services\Notes\FolderTree;
use App\Services\Notes\Labels;
use App\Services\Notes\Mentions;
use App\Services\Notes\Templates;
use App\Services\Update\UpdateCheck;
use App\Support\Format;
use App\Support\Selection;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Session;
use Livewire\Component;

/** Column 1: smart rows, folder tree, labels. */
final class Sidebar extends Component
{
    use ReportsAccessDenied;

    #[Reactive]
    #[Allow(Role::Reader)]
    public string $view = 'all';

    /** @var list<string> expanded folders – a device matter, hence in the session */
    #[Session(key: 'notes.expanded')]
    public array $expanded = [];

    /** The folder whose name is being edited. */
    public ?string $renaming = null;

    #[On(Events::TREE_CHANGED)]
    #[On(Events::NOTE_SAVED)]
    #[On(Events::INBOX_CHANGED)]
    #[Allow(Role::Reader)]
    public function refresh(): void {}

    #[Allow(Role::Reader)]
    public function select(string $view): void
    {
        $this->dispatch(Events::SELECT_VIEW, view: $view);
        $this->dispatch(Events::DRAWER, open: false);
    }

    #[Allow(Role::Reader)]
    public function toggle(string $id): void
    {
        $this->expanded = in_array($id, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$id]))
            : [...$this->expanded, $id];
    }

    #[On(Events::EXPAND_FOLDER)]
    #[Allow(Role::Reader)]
    public function expand(string $id): void
    {
        if (! in_array($id, $this->expanded, true)) {
            $this->expanded[] = $id;
        }
    }

    /** No change of view: the new folder wants to be named first. */
    public function addFolder(Folders $folders, ?string $parentId = null): void
    {
        $parentId ??= Selection::parse($this->view)->folderId();
        $folder = $folders->create($parentId);
        if ($parentId !== null) {
            $this->expand($parentId);
        }
        $this->renaming = $folder->id;
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function rename(Folders $folders, string $id, string $name): void
    {
        $folder = Folder::find($id);
        if ($folder !== null) {
            $folders->rename($folder, $name);
            $this->dispatch(Events::TREE_CHANGED);
        }
        $this->renaming = null;
    }

    public function startRename(string $id): void
    {
        $this->renaming = $id;
    }

    public function setColor(Folders $folders, string $id, string $color): void
    {
        $this->withFolder($id, fn (Folder $folder) => $folders->setColor($folder, $color));
    }

    public function setIcon(Folders $folders, string $id, string $icon): void
    {
        $this->withFolder($id, fn (Folder $folder) => $folders->setIcon($folder, $icon));
    }

    public function moveFolder(Folders $folders, string $id, ?string $parentId): void
    {
        $this->withFolder($id, function (Folder $folder) use ($folders, $parentId): void {
            $folders->move($folder, $parentId);
            if ($parentId !== null && $parentId !== '') {
                $this->expand($parentId);
            }
        });
    }

    /** The folder with everything in it as a template – 'exists' while one of that name would be replaced without `replace`. */
    public function saveFolderAsTemplate(Templates $templates, string $id, string $name, bool $replace = false): string
    {
        $folder = Folder::find($id);
        if ($folder === null) {
            return 'missing';
        }
        if (! $replace && $templates->named($name, structure: true) !== null) {
            return 'exists';
        }
        $templates->createFromFolder($folder, $name);

        return 'saved';
    }

    public function trashFolder(Folders $folders, string $id): void
    {
        $this->withFolder($id, fn (Folder $folder) => $folders->trash($folder));
    }

    /** How many notes trashing would take along – for the confirmation. */
    #[Allow(Role::Reader)]
    public function folderNoteCount(string $id): int
    {
        $folder = Folder::find($id);

        return $folder !== null ? Note::whereIn('folder_id', [$folder->id, ...$folder->descendantIds()])->count() : 0;
    }

    public function createLabel(Labels $labels, string $name): void
    {
        $label = $labels->create($name);
        if ($label !== null) {
            $this->select(Selection::tagged($label)->key());
        }
    }

    public function renameLabel(Labels $labels, string $from, string $to): void
    {
        $target = $labels->rename($from, $to);
        if ($target !== null && Selection::parse($this->view)->is(SelectionKind::Tag, $from)) {
            $this->dispatch(Events::SELECT_VIEW, view: Selection::tagged($target)->key());
        }
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function deleteLabel(Labels $labels, string $name): void
    {
        $labels->delete($name);
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function render(Mentions $mentions, UpdateCheck $updates, FolderAccess $access, FolderSharing $sharing): View
    {
        $tree = FolderTree::load();
        $byParent = $tree->all()->groupBy(fn (Folder $folder): string => $folder->parent_id ?? '');

        return view('livewire.sidebar', [
            'selection' => Selection::parse($this->view),
            'byParent' => $byParent,
            'rights' => $this->folderRights($tree->all(), $access, $sharing),
            'counts' => Note::query()->whereNotNull('folder_id')->select('folder_id', DB::raw('count(*) as n'))->groupBy('folder_id')->pluck('n', 'folder_id'),
            'labels' => $this->labels(),
            'tree' => $this->flatTree($tree),
            'total' => Note::query()->count(),
            'pinned' => Note::where('pinned', true)->count(),
            'trash' => Note::onlyTrashed()->count() + Folder::onlyTrashed()->whereNull('trashed_with')->count(),
            'people' => User::query()->count(),
            // Alone on the instance, the inbox only holds what one called oneself into.
            'hasInbox' => Mention::where('to_user_id', Auth::id())->exists(),
            'unseen' => $mentions->unseenCount((int) Auth::id()),
            'newVersion' => Auth::user()?->isAdmin() ? $updates->available() : null,
        ]);
    }

    /** @param  callable(Folder): mixed  $change */
    private function withFolder(string $id, callable $change): void
    {
        $folder = Folder::find($id);
        if ($folder !== null) {
            $change($folder);
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    /**
     * What the signed-in account may do with each folder, and who else sees it –
     * worked out here once instead of in every row of the tree.
     *
     * Only top-level folders are shared; their owners and how many people see
     * them come in two queries. `sharing` is null for a folder everyone sees.
     *
     * @param  Collection<int, Folder>  $folders
     * @return array<string, array{writable:bool, canShare:bool, sharing:array{icon:string, hint:string}|null}>
     */
    private function folderRights(Collection $folders, FolderAccess $access, FolderSharing $sharing): array
    {
        /** @var User $user */
        $user = Auth::user();
        $topLevel = new EloquentCollection($folders->whereNull('parent_id')->values()->all());
        $topLevel->loadMissing('owner');
        $shares = DB::table('folder_shares')->whereIn('folder_id', $topLevel->modelKeys())
            ->select('folder_id', DB::raw('count(*) as n'))->groupBy('folder_id')->pluck('n', 'folder_id');

        $rights = [];
        foreach ($folders as $folder) {
            $writable = $access->canWrite($folder->id);
            $rights[$folder->id] = [
                'writable' => $writable,
                'canShare' => $sharing->mayManage($user, $folder),
                'sharing' => $folder->parent_id === null && $folder->isRestricted()
                    ? self::sharingNote($folder, $user, (int) ($shares[$folder->id] ?? 0), $writable)
                    : null,
            ];
        }

        return $rights;
    }

    /** @return array{icon:string, hint:string} */
    private static function sharingNote(Folder $folder, User $user, int $others, bool $writable): array
    {
        if ($folder->owner_id !== $user->id) {
            $owner = ['name' => $folder->owner->name ?? __('jemandem')];

            return [
                'icon' => $writable ? 'people' : 'eye',
                'hint' => $writable ? __('Mit dir geteilt von :name', $owner) : __('Mit dir geteilt von :name – nur zum Lesen', $owner),
            ];
        }

        return $others === 0
            ? ['icon' => 'lock', 'hint' => __('Nur für dich')]
            : ['icon' => 'people', 'hint' => __('Für dich und :people', ['people' => Format::count($others, 'weitere Person', 'weitere Personen')])];
    }

    /**
     * Labels with their number of notes (outside the trash), sorted naturally.
     *
     * @return Collection<int, array{name:string, count:int}>
     */
    private function labels(): Collection
    {
        $counts = DB::table('note_label')
            // Only notes this account sees count (App\Models\Scopes\VisibleNotes) – outside the trash.
            ->whereIn('note_label.note_id', Note::query()->select('notes.id'))
            ->select('label', DB::raw('count(*) as n'))
            ->groupBy('label')
            ->pluck('n', 'label');

        return Label::orderBy('name')->pluck('name')
            ->merge($counts->keys())
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn (string $name): array => ['name' => $name, 'count' => (int) ($counts[$name] ?? 0)]);
    }

    /**
     * The tree as a flat list in display order – for the browser's move menu.
     *
     * @return list<array{id:string, parentId:?string, name:string, icon:string, color:string, readOnly:bool, audience:string, audienceName:string}>
     */
    private function flatTree(FolderTree $tree, ?string $parentId = null): array
    {
        $rows = [];
        foreach ($tree->childrenOf($parentId) as $folder) {
            $rows[] = [
                'id' => $folder->id,
                'parentId' => $folder->parent_id,
                'name' => $folder->name,
                'icon' => $folder->iconName(),
                'color' => $folder->colorValue(),
                // Shared only for reading – no target for moving things in.
                'readOnly' => ! app(FolderAccess::class)->canWrite($folder->id),
                // Who sees what lies here – moving out of a restricted folder asks first (resources/js/ui/audience.ts).
                'audience' => app(FolderAccess::class)->current()?->audienceOf($folder->id) ?? 'all',
                'audienceName' => $tree->root($folder->id)->name ?? $folder->name,
            ];
            array_push($rows, ...$this->flatTree($tree, $folder->id));
        }

        return $rows;
    }
}
