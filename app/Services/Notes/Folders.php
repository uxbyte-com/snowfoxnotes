<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Folder;
use App\Models\Note;
use App\Services\Access\ChecksPolicies;
use App\Services\Access\FolderSharing;
use App\Support\Palette;
use Illuminate\Support\Facades\DB;

/**
 * Everything that changes folders: create, rename, colour, move, trash,
 * restore, delete for good.
 */
final readonly class Folders
{
    use ChecksPolicies;

    private const NAME_MAX_LENGTH = 200;

    public function __construct(private Housekeeping $housekeeping, private FolderSharing $sharing) {}

    /** Without a name it is called "Neuer Ordner" – in the current language. */
    public function create(?string $parentId, ?string $name = null, ?string $id = null): Folder
    {
        if ($parentId !== null && ! Folder::whereKey($parentId)->exists()) {
            $parentId = null;
        }
        $this->authorize('create', [Folder::class, $parentId]);

        return Folder::forceCreate([
            'id' => $id,
            'parent_id' => $parentId,
            'name' => mb_substr(trim($name ?? '') ?: __('Neuer Ordner'), 0, self::NAME_MAX_LENGTH),
            'color' => $this->colorFor($parentId),
            'position' => $this->nextPosition($parentId),
        ]);
    }

    /**
     * The folder at the end of a path of names below `$parentId` – missing
     * folders on the way are created. Names compare case-insensitively.
     *
     * @param  list<string>  $names
     */
    public function findOrCreatePath(?string $parentId, array $names): ?string
    {
        foreach ($names as $name) {
            $existing = Folder::where('parent_id', $parentId)->whereRaw('lower(name) = lower(?)', [$name])->first();
            $parentId = ($existing ?? $this->create($parentId, $name))->id;
        }

        return $parentId;
    }

    /** Subfolders inherit the colour; top-level folders get one not yet taken. */
    public function colorFor(?string $parentId): string
    {
        if ($parentId !== null && ($parent = Folder::withTrashed()->find($parentId))) {
            return $parent->color;
        }
        $used = Folder::query()->roots()->pluck('color')->all();
        foreach (array_keys(Palette::FOLDER_COLORS) as $color) {
            if (! in_array($color, $used, true)) {
                return $color;
            }
        }

        return Palette::DEFAULT_COLOR;
    }

    public function nextPosition(?string $parentId): int
    {
        return (int) Folder::withTrashed()->where('parent_id', $parentId)->max('position') + 1;
    }

    public function rename(Folder $folder, string $name): void
    {
        $name = trim($name);
        if ($name !== '') {
            $this->authorize('update', $folder);
            $folder->update(['name' => mb_substr($name, 0, self::NAME_MAX_LENGTH)]);
        }
    }

    /** Sets the colour of a top-level folder and recolours its whole subtree. */
    public function setColor(Folder $folder, string $color): void
    {
        $this->authorize('update', $folder);
        if (Palette::isColor($color)) {
            Folder::withTrashed()->whereIn('id', [$folder->id, ...$folder->descendantIds()])->update(['color' => $color]);
        }
    }

    /** Only this one row – unlike the colour, the icon is not inherited. */
    public function setIcon(Folder $folder, string $icon): void
    {
        $this->authorize('update', $folder);
        $folder->update(['icon' => Palette::icon($icon) === Palette::DEFAULT_ICON ? null : $icon]);
    }

    /**
     * Puts a folder under a new parent at position `index` and renumbers the
     * siblings. A folder may not move into itself or one of its descendants.
     *
     * @return bool false when the move is not allowed
     */
    public function move(Folder $folder, ?string $parentId, int $index = PHP_INT_MAX): bool
    {
        if ($parentId === $folder->id) {
            return false;
        }
        $descendants = $folder->descendantIds();
        if ($parentId !== null && in_array($parentId, $descendants, true)) {
            return false;
        }
        $parent = $parentId !== null ? Folder::find($parentId) : null;
        if ($parentId !== null && $parent === null) {
            return false;
        }

        $oldParentId = $folder->parent_id;
        // Sorting within its parent is everyone's own business – even folders shared for reading move up and down.
        if ($oldParentId !== $parentId) {
            $this->authorize('move', [$folder, $parentId]);
        }
        DB::transaction(function () use ($folder, $parentId, $index, $parent, $descendants): void {
            $siblings = Folder::where('parent_id', $parentId)
                ->where('id', '!=', $folder->id)
                ->ordered()
                ->get()
                ->all();
            array_splice($siblings, max(0, min($index, count($siblings))), 0, [$folder]);
            foreach ($siblings as $position => $sibling) {
                if ($sibling->id !== $folder->id && $sibling->position !== $position) {
                    $sibling->timestamps = false;
                    $sibling->update(['position' => $position]);
                }
            }
            $color = $parent !== null ? $parent->color : $folder->color;
            $folder->update([
                'parent_id' => $parentId,
                'position' => array_search($folder, $siblings, true),
                'color' => $color,
            ]);
            if ($descendants !== []) {
                Folder::withTrashed()->whereIn('id', $descendants)->update(['color' => $color]);
            }
        });
        // Who sees it moves with it (App\Services\Access\FolderSharing).
        if ($oldParentId !== $parentId) {
            $this->sharing->carryOver($folder, $oldParentId);
        }

        return true;
    }

    /**
     * Moves a folder with its subfolders and notes into the trash. What was
     * trashed before stays untouched – so it does not come back on restore.
     *
     * @return int number of notes trashed along
     */
    public function trash(Folder $folder): int
    {
        $this->authorize('delete', $folder);
        $now = now();
        $subtree = [$folder->id, ...$folder->descendantIds()];

        return DB::transaction(function () use ($folder, $subtree, $now): int {
            Folder::whereIn('id', $subtree)
                ->where('id', '!=', $folder->id)
                ->update(['deleted_at' => $now, 'trashed_with' => $folder->id]);
            $folder->trashed_with = null;
            $folder->save();
            $folder->delete();

            $notes = Note::whereIn('folder_id', $subtree)->get();
            foreach ($notes as $note) {
                $note->timestamps = false;
                $note->forceFill(['pinned' => false, 'trashed_with_folder' => $folder->id])->save();
                $note->delete();
            }

            return $notes->count();
        });
    }

    /** Brings a folder back – with everything its trashing took along. */
    public function restore(Folder $folder): void
    {
        $this->authorize('restore', $folder);
        $oldParentId = $folder->parent_id;
        $parentAlive = $oldParentId === null || Folder::whereKey($oldParentId)->exists();
        DB::transaction(function () use ($folder, $parentAlive): void {
            $folder->restore();
            $folder->forceFill([
                'trashed_with' => null,
                'parent_id' => $parentAlive ? $folder->parent_id : null,
                'position' => $parentAlive ? $folder->position : $this->nextPosition(null),
            ])->save();
            Folder::onlyTrashed()
                ->where('trashed_with', $folder->id)
                ->update(['deleted_at' => null, 'trashed_with' => null]);
            foreach (Note::onlyTrashed()->where('trashed_with_folder', $folder->id)->get() as $note) {
                $note->timestamps = false;
                $note->restore();
                $note->forceFill(['trashed_with_folder' => null])->save();
            }
        });
        // Back at the top level because its parent is gone: it keeps who saw it there – a private subfolder stays private.
        if (! $parentAlive) {
            $this->sharing->carryOver($folder, $oldParentId);
        }
    }

    /** Removes a folder for good, with its subfolders and their notes. */
    public function deleteForever(Folder $folder): void
    {
        $this->authorize('forceDelete', $folder);
        $subtree = [$folder->id, ...$folder->descendantIds()];
        DB::transaction(function () use ($subtree): void {
            foreach (Note::withTrashed()->whereIn('folder_id', $subtree)->get() as $note) {
                $note->forceDelete();
            }
            Folder::withTrashed()->whereIn('id', $subtree)->forceDelete();
        });
        $this->housekeeping->pruneFiles();
    }
}
