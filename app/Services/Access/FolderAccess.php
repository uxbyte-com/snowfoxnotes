<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\FolderAudience;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\User;
use App\Support\Text\Markdown;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Who sees and changes which folders and notes – the one place that decides.
 *
 * Reading is filtered by global scopes on Note and Folder (App\Models\Scopes):
 * whatever asks – a list, the search, the assistant, MCP, an offline package –
 * only ever gets what the signed-in account may see. Writing is checked by the
 * policies (App\Policies), which App\Services\Notes\Notes and Folders ask before
 * every change; the rules they apply are here.
 *
 * Nobody signed in (console, queue, the very first setup) sees everything.
 * Housekeeping that must see everything – purging the trash, pruning files,
 * the search index – runs inside `unrestricted()`. While no folder on the
 * instance is restricted, nothing is filtered at all.
 */
#[Singleton]
final class FolderAccess
{
    private static int $unrestricted = 0;

    /** @var array<int, AccessView> */
    private array $views = [];

    private ?bool $anyRestricted = null;

    /** @var array<int, array<string, true>> per AccessView (spl_object_id) */
    private array $hiddenFiles = [];

    /**
     * Runs `$work` seeing everything – for housekeeping, never for what a
     * person asked to see.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function unrestricted(callable $work): mixed
    {
        self::$unrestricted++;
        try {
            return $work();
        } finally {
            self::$unrestricted--;
        }
    }

    /** What the signed-in account may do – null: no limits (nobody signed in, housekeeping, nothing restricted). */
    public function current(): ?AccessView
    {
        if (self::$unrestricted > 0) {
            return null;
        }
        $user = Auth::user();

        return $user instanceof User ? $this->for($user) : null;
    }

    public function for(User $user): ?AccessView
    {
        $this->anyRestricted ??= DB::table('folders')->where('audience', FolderAudience::Restricted->value)->exists();
        if (! $this->anyRestricted) {
            return null;
        }

        return $this->views[$user->id] ??= AccessView::build($user);
    }

    /** May the signed-in account change what lies in this folder (null: outside any folder)? */
    public function canWrite(?string $folderId): bool
    {
        $user = Auth::user();

        return $this->userCanWrite($user instanceof User ? $user : null, $folderId);
    }

    /** The same for any account – null: nobody signed in, who has no limits. */
    public function userCanWrite(?User $user, ?string $folderId): bool
    {
        if (self::$unrestricted > 0 || $user === null) {
            return true;
        }

        return $this->for($user)?->canWrite($folderId) ?? $user->canWrite();
    }

    public function userCanSee(?User $user, ?string $folderId): bool
    {
        if (self::$unrestricted > 0 || $user === null) {
            return true;
        }

        return $this->for($user)?->canSee($folderId) ?? true;
    }

    /** May this account take something from one place to another (App\Services\Access\AccessView::mayMove)? */
    public function userMayMove(?User $user, ?string $from, ?string $to): bool
    {
        if (self::$unrestricted > 0 || $user === null) {
            return true;
        }

        return $this->for($user)?->mayMove($from, $to) ?? true;
    }

    /**
     * Files only notes the account may not see refer to – by their text, a
     * stored version or as their PDF. Images and attachments go by the note
     * that holds them; whoever cannot see the note does not get the file.
     *
     * Worked out once per request and account – it reads the text of notes.
     *
     * @return array<string, true>
     */
    public function hiddenFileIds(): array
    {
        $view = $this->current();
        if ($view === null) {
            return [];
        }

        return $this->hiddenFiles[spl_object_id($view)] ??= self::unrestricted(function () use ($view): array {
            $folders = $view->visibleFolderIds();
            $hidden = [];
            $hiddenNotes = Note::withTrashed()->whereNotNull('folder_id')->whereNotIn('folder_id', $folders);
            foreach ((clone $hiddenNotes)->get(['id', 'markdown', 'pdf_file_id']) as $note) {
                foreach ([...Markdown::fileIds($note->markdown), $note->pdf_file_id] as $id) {
                    $hidden[(string) $id] = true;
                }
            }
            foreach (NoteVersion::whereIn('note_id', $hiddenNotes->select('id'))->pluck('markdown') as $markdown) {
                foreach (Markdown::fileIds((string) $markdown) as $id) {
                    $hidden[$id] = true;
                }
            }
            unset($hidden['']);
            if ($hidden === []) {
                return [];
            }
            // A file a visible note shows as well stays visible.
            $visibleNotes = Note::withTrashed()->where(fn ($query) => $query->whereNull('folder_id')->orWhereIn('folder_id', $folders));
            foreach ($visibleNotes->get(['markdown', 'pdf_file_id']) as $note) {
                foreach ([...Markdown::fileIds($note->markdown), $note->pdf_file_id] as $id) {
                    unset($hidden[(string) $id]);
                }
            }

            return $hidden;
        });
    }

    /**
     * Every folder only some people see – restricted top-level folders with
     * what lies in them. Whoever asks gets the same answer.
     *
     * @return list<string>
     */
    public function restrictedFolderIds(): array
    {
        return AccessView::restrictedFolderIds();
    }

    public function canSeeFile(string $fileId): bool
    {
        return ! isset($this->hiddenFileIds()[$fileId]);
    }

    /** Folders moved, created or shared differently – work it out anew. */
    public function forget(): void
    {
        $this->views = [];
        $this->anyRestricted = null;
        $this->hiddenFiles = [];
    }
}
