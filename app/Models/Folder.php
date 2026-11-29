<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FolderAudience;
use App\Models\Concerns\HasPrefixedId;
use App\Models\Scopes\VisibleFolders;
use App\Observers\FolderObserver;
use App\Support\Palette;
use Database\Factories\FolderFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A folder. There is exactly one kind of structure; every folder can hold
 * subfolders and notes, without a depth limit.
 *
 * @property string $id
 * @property string|null $parent_id
 * @property string $name
 * @property string $color
 * @property string|null $icon
 * @property int $position
 * @property string|null $trashed_with
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int|null $owner_id who may decide who sees it – only top-level folders
 * @property FolderAudience $audience only top-level folders; subfolders take their root's
 */
#[Fillable(['parent_id', 'name', 'color', 'icon', 'position'])]
#[DateFormat('Y-m-d H:i:s.v')]
#[ObservedBy(FolderObserver::class)]
#[ScopedBy(VisibleFolders::class)]
class Folder extends Model
{
    /** @use HasFactory<FolderFactory> */
    use HasFactory, HasPrefixedId, SoftDeletes;

    public const ID_PREFIX = 'fd_';

    protected $attributes = ['audience' => 'everyone'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'audience' => FolderAudience::class];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<User, $this, Pivot> who else sees it, `can_write` on the pivot */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'folder_shares')->withPivot('can_write');
    }

    public function isRestricted(): bool
    {
        return $this->audience === FolderAudience::Restricted;
    }

    /** @return BelongsTo<Folder, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    /** @return HasMany<Folder, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Folder::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function roots(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }

    public function colorValue(): string
    {
        return Palette::color($this->color);
    }

    public function iconName(): string
    {
        return Palette::icon($this->icon);
    }

    /**
     * All descendants (without itself), trashed ones included.
     *
     * @param  Collection<int, Folder>|null  $all  all folders, when the caller already has them
     * @return list<string>
     */
    public function descendantIds(?Collection $all = null): array
    {
        $all ??= Folder::withTrashed()->get(['id', 'parent_id']);
        $byParent = $all->groupBy('parent_id');
        $result = [];
        // A cycle (an imported backup, two moves at once) must not run forever.
        $seen = [$this->id => true];
        $queue = [$this->id];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($byParent->get($current, []) as $child) {
                if (isset($seen[$child->id])) {
                    continue;
                }
                $seen[$child->id] = true;
                $result[] = $child->id;
                $queue[] = $child->id;
            }
        }

        return $result;
    }

    /**
     * @return list<Folder>
     */
    public function path(): array
    {
        $path = [];
        $visited = [];
        $current = $this;
        while ($current !== null && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            array_unshift($path, $current);
            $current = $current->parent_id !== null ? Folder::withTrashed()->find($current->parent_id) : null;
        }

        return $path;
    }
}
