<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Folder;
use Illuminate\Database\Eloquent\Collection;

/**
 * All folders loaded once, for walking the tree without a query per step:
 * paths for display, subtrees for selections.
 */
final class FolderTree
{
    /** @var array<string, Folder> */
    private array $byId = [];

    /** @var array<string, list<Folder>> children per parent id ('' = top level) */
    private array $children = [];

    /** @var array<string, list<string>> */
    private array $paths = [];

    /** @param  Collection<int, Folder>  $folders  in display order */
    public function __construct(private readonly Collection $folders)
    {
        foreach ($folders as $folder) {
            $this->byId[$folder->id] = $folder;
            $this->children[$folder->parent_id ?? ''][] = $folder;
        }
    }

    /** The folders that are not in the trash, in display order. */
    public static function load(): self
    {
        return new self(Folder::query()->ordered()->get());
    }

    /** All folders including trashed ones – for paths of notes in the trash. */
    public static function loadWithTrashed(): self
    {
        return new self(Folder::withTrashed()->ordered()->get());
    }

    /** @return Collection<int, Folder> */
    public function all(): Collection
    {
        return $this->folders;
    }

    public function find(?string $id): ?Folder
    {
        return $id !== null ? ($this->byId[$id] ?? null) : null;
    }

    /** @return list<Folder> */
    public function childrenOf(?string $parentId): array
    {
        return $this->children[$parentId ?? ''] ?? [];
    }

    /**
     * Names from the top level down to the folder; empty for none.
     *
     * @return list<string>
     */
    public function pathNames(?string $id): array
    {
        if ($id === null || ! isset($this->byId[$id])) {
            return [];
        }
        if (isset($this->paths[$id])) {
            return $this->paths[$id];
        }
        $names = [];
        $visited = [];
        $current = $this->byId[$id];
        while ($current !== null && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            array_unshift($names, $current->name);
            $current = $current->parent_id !== null ? ($this->byId[$current->parent_id] ?? null) : null;
        }

        return $this->paths[$id] = $names;
    }

    public function path(?string $id, string $separator = ' › '): string
    {
        return implode($separator, $this->pathNames($id));
    }

    /** The top-level folder above (or being) the given one. */
    public function root(?string $id): ?Folder
    {
        $current = $this->find($id);
        $visited = [];
        while ($current?->parent_id !== null && ! isset($visited[$current->id]) && isset($this->byId[$current->parent_id])) {
            $visited[$current->id] = true;
            $current = $this->byId[$current->parent_id];
        }

        return $current;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function withDescendants(array $ids): array
    {
        $found = [];
        $queue = array_values(array_filter($ids, fn (string $id): bool => isset($this->byId[$id])));
        while ($queue !== []) {
            $current = array_shift($queue);
            if (isset($found[$current])) {
                continue;
            }
            $found[$current] = true;
            foreach ($this->childrenOf($current) as $child) {
                $queue[] = $child->id;
            }
        }

        return array_keys($found);
    }
}
