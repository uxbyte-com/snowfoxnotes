<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\SelectionKind;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * What the middle column shows – as a string in the address:
 * `all`, `pinned`, `trash`, `media`, `inbox`, `calendar:YYYY-MM-DD`, `templates`, `tag:NAME`, `folder:ID`.
 */
final readonly class Selection
{
    public function __construct(
        public SelectionKind $kind,
        public ?string $value = null,
    ) {}

    public static function parse(?string $view): self
    {
        $parts = explode(':', $view ?? '', 2);
        $kind = SelectionKind::tryFrom($parts[0]);
        $value = $parts[1] ?? null;
        if ($kind === SelectionKind::Calendar) {
            return self::calendar(Day::valid($value) ?? Day::today());
        }
        if ($kind === null || $kind->hasValue() !== ($value !== null)) {
            return new self(SelectionKind::All);
        }

        return new self($kind, $value);
    }

    public static function folder(string $id): self
    {
        return new self(SelectionKind::Folder, $id);
    }

    public static function calendar(string $day): self
    {
        return new self(SelectionKind::Calendar, $day);
    }

    /** The notes with a label (`tag()` already reads the name back, hence not `tag()`). */
    public static function tagged(string $name): self
    {
        return new self(SelectionKind::Tag, $name);
    }

    public function key(): string
    {
        return $this->value === null ? $this->kind->value : $this->kind->value.':'.$this->value;
    }

    public function is(SelectionKind $kind, ?string $value = null): bool
    {
        return $this->kind === $kind && ($value === null || $this->value === $value);
    }

    public function folderId(): ?string
    {
        return $this->kind === SelectionKind::Folder ? $this->value : null;
    }

    public function tag(): ?string
    {
        return $this->kind === SelectionKind::Tag ? $this->value : null;
    }

    public function day(): ?string
    {
        return $this->kind === SelectionKind::Calendar ? $this->value : null;
    }

    public function listsNotes(): bool
    {
        return $this->kind->listsNotes();
    }

    /** Does the target still exist? Otherwise the view falls back to "Alle Notizen". */
    public function exists(): bool
    {
        return match ($this->kind) {
            SelectionKind::Folder => Folder::whereKey($this->value)->exists(),
            SelectionKind::Tag => Label::whereKey($this->value)->exists()
                || Note::whereHas('labels', fn (Builder $query) => $query->where('name', $this->value))->exists(),
            // Templates make notes – nothing for readers.
            SelectionKind::Templates => (bool) Auth::user()?->canWrite(),
            default => true,
        };
    }

    public function title(): string
    {
        return match ($this->kind) {
            SelectionKind::Tag => '#'.$this->value,
            SelectionKind::Folder => Folder::withTrashed()->find($this->value)->name ?? SelectionKind::Folder->title(),
            default => $this->kind->title(),
        };
    }

    /** @return Builder<Note> the notes of this view, still without search and sorting */
    public function notes(): Builder
    {
        return match ($this->kind) {
            SelectionKind::Pinned => Note::query()->where('pinned', true),
            SelectionKind::Trash => Note::onlyTrashed(),
            SelectionKind::Tag => Note::query()->whereHas('labels', fn (Builder $query) => $query->where('name', $this->value)),
            SelectionKind::Folder => Note::query()->where('folder_id', $this->value),
            SelectionKind::Calendar => Note::query()->where('date', $this->value),
            SelectionKind::Media, SelectionKind::Inbox, SelectionKind::Templates => Note::query()->whereRaw('0 = 1'),
            SelectionKind::All => Note::query(),
        };
    }
}
