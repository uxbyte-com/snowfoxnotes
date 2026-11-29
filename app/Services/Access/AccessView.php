<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\FolderAudience;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one account may see and change, worked out once from all folders
 * (trashed ones too). A folder takes the audience of its top-level folder:
 * for everyone, or – restricted – for its owner and whoever it is shared with.
 *
 * Read straight from the tables, never through the models: their global
 * scopes ask this very class.
 */
final readonly class AccessView
{
    /**
     * @param  array<string, true>  $visible  folder ids
     * @param  array<string, true>  $writable  folder ids
     * @param  array<string, string>  $roots  folder id => id of its top-level folder
     * @param  array<string, true>  $restricted  ids of restricted top-level folders
     * @param  array<string, true>  $owned  ids of restricted top-level folders this account owns
     */
    private function __construct(
        private array $visible,
        private array $writable,
        private array $roots,
        private array $restricted,
        private array $owned,
        private bool $mayWrite,
    ) {}

    public static function build(User $user): self
    {
        $folders = DB::table('folders')->get(['id', 'parent_id', 'audience', 'owner_id'])->keyBy('id');
        $shares = DB::table('folder_shares')->where('user_id', $user->id)->pluck('can_write', 'folder_id');

        $visible = [];
        $writable = [];
        $roots = [];
        $restrictedRoots = [];
        $owned = [];
        foreach ($folders as $id => $folder) {
            $root = self::findRoot((string) $id, $folders);
            $roots[(string) $id] = $root;
            $top = $folders->get($root);
            $restricted = $top !== null && $top->audience === FolderAudience::Restricted->value;
            if (! $restricted) {
                $visible[(string) $id] = true;
                $writable[(string) $id] = true;

                continue;
            }
            $restrictedRoots[$root] = true;
            $owns = (int) $top->owner_id === $user->id;
            if ($owns) {
                $owned[$root] = true;
            }
            if ($owns || $shares->has($root)) {
                $visible[(string) $id] = true;
            }
            if ($owns || (bool) $shares->get($root)) {
                $writable[(string) $id] = true;
            }
        }

        return new self($visible, $writable, $roots, $restrictedRoots, $owned, $user->canWrite());
    }

    /** @return list<string> */
    public static function restrictedFolderIds(): array
    {
        $folders = DB::table('folders')->get(['id', 'parent_id', 'audience'])->keyBy('id');

        $ids = array_map('strval', $folders->keys()->all());

        return array_values(array_filter($ids, fn (string $id): bool => $folders->get(self::findRoot($id, $folders))?->audience === FolderAudience::Restricted->value));
    }

    /** @return list<string> */
    public function visibleFolderIds(): array
    {
        return array_map('strval', array_keys($this->visible));
    }

    /** Notes outside any folder are for everyone. */
    public function canSee(?string $folderId): bool
    {
        return $folderId === null || isset($this->visible[$folderId]);
    }

    /** Write access to the folder – the role decides on top (readers write nowhere). */
    public function canWrite(?string $folderId): bool
    {
        return $this->mayWrite && ($folderId === null || isset($this->writable[$folderId]));
    }

    /**
     * Who sees what lies in a folder, as a key: `all`, or `restricted:<top-level folder>`.
     * Two places with the same key are seen by the same people.
     */
    public function audienceOf(?string $folderId): string
    {
        $root = $folderId !== null ? ($this->roots[$folderId] ?? null) : null;

        return $root !== null && isset($this->restricted[$root]) ? 'restricted:'.$root : 'all';
    }

    /**
     * May something move from one place to another? Within the same audience
     * always; out of a restricted folder to other people only for its owner –
     * only they decide who sees it.
     */
    public function mayMove(?string $from, ?string $to): bool
    {
        $source = $this->audienceOf($from);
        if ($source === 'all' || $source === $this->audienceOf($to)) {
            return true;
        }

        return isset($this->owned[substr($source, strlen('restricted:'))]);
    }

    /** The top-level folder whose audience a folder has. */
    public function rootOf(string $folderId): ?string
    {
        return $this->roots[$folderId] ?? null;
    }

    /**
     * Walks up to the top-level folder – stops on a cycle, which a broken
     * import could leave behind.
     *
     * @param  Collection<array-key, \stdClass>  $folders  rows with `parent_id`
     */
    private static function findRoot(string $id, Collection $folders): string
    {
        $seen = [];
        while (($parent = $folders->get($id)?->parent_id) !== null && ! isset($seen[$id]) && $folders->has($parent)) {
            $seen[$id] = true;
            $id = (string) $parent;
        }

        return $id;
    }
}
