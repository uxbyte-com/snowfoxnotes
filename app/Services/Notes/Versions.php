<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\VersionReason;
use App\Models\Note;
use App\Models\NoteVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Version history per note.
 *
 * Not every change is kept – otherwise every keystroke would create an entry.
 * A version is taken when enough time has passed since the last one or the
 * text changed a lot (by the AI, for instance). Limits in config/notes.php.
 */
final readonly class Versions
{
    public function maxPerNote(): int
    {
        return (int) config('notes.versions.max_per_note');
    }

    public function isLargeChange(string $previous, string $next): bool
    {
        $longer = max(mb_strlen($previous), mb_strlen($next));
        if ($longer === 0) {
            return false;
        }

        return abs(mb_strlen($previous) - mb_strlen($next)) / $longer >= (float) config('notes.versions.large_change_ratio');
    }

    public function shouldSnapshot(string $previous, string $next, ?Carbon $lastVersionAt, Carbon $now): bool
    {
        if (trim($previous) === trim($next)) {
            return false;
        }
        // The very first content of an empty note is nothing to bring back.
        if (trim($previous) === '') {
            return false;
        }
        if ($lastVersionAt === null || $this->isLargeChange($previous, $next)) {
            return true;
        }

        return $lastVersionAt->diffInSeconds($now, true) >= (int) config('notes.versions.quiet_seconds');
    }

    /** Keeps the current state when the rules ask for it – call before saving new content. */
    public function snapshotBefore(Note $note, string $nextMarkdown): void
    {
        $last = $note->versions()->max('saved_at');
        $lastAt = $last !== null ? Carbon::parse($last) : null;
        $markdown = $note->getOriginal('markdown') ?? $note->markdown;
        if (! $this->shouldSnapshot($markdown, $nextMarkdown, $lastAt, now())) {
            return;
        }
        $this->store($note, $note->getOriginal('title') ?? $note->title, $markdown, $note->updated_at ?? now());
    }

    /** Stores a state and trims the list to the newest ones. */
    public function store(
        Note $note,
        string $title,
        string $markdown,
        Carbon $at,
        VersionReason $reason = VersionReason::Auto,
    ): ?NoteVersion {
        if (trim($markdown) === '') {
            return null;
        }
        $version = NoteVersion::create([
            'note_id' => $note->id,
            'title' => $title,
            'markdown' => $markdown,
            'saved_at' => $at,
            'reason' => $reason,
        ]);
        $keep = NoteVersion::where('note_id', $note->id)
            ->orderByDesc('saved_at')
            ->orderByDesc('id')
            ->limit($this->maxPerNote())
            ->pluck('id');
        NoteVersion::where('note_id', $note->id)->whereNotIn('id', $keep)->delete();

        return $version;
    }

    public function clearAll(): int
    {
        return NoteVersion::query()->delete();
    }

    /** Roughly how much space the stored versions take: the summed length of their markdown. */
    public function storedBytes(): int
    {
        return (int) NoteVersion::query()->sum(DB::raw('length(markdown)'));
    }
}
