<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Folder;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Access\FolderAccess;
use App\Settings\InstanceSettings;
use App\Support\Text\Markdown;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Cleaning up behind the users: the trash after its period, and files nothing
 * points to any more. Shared webspace has no cron, so this runs lazily on
 * requests (`maybePurgeTrash`) and on demand in the settings.
 */
final readonly class Housekeeping
{
    public function __construct(private InstanceSettings $settings) {}

    /**
     * Removes from the trash what has been in it too long – on the server,
     * after the shared period. At most once per interval.
     */
    public function maybePurgeTrash(): void
    {
        $now = time();
        if ($now - $this->settings->lastPurgeAt() < (int) config('notes.trash.purge_interval_seconds')) {
            return;
        }
        $this->settings->markPurged($now);
        try {
            $this->purgeOldTrash();
        } catch (Throwable) {
            // Cleaning up is a side matter – it must never hold anything up.
        }
    }

    /** @return int number of notes and folders removed */
    public function purgeOldTrash(?int $days = null): int
    {
        // The shared period applies to everyone's trash – private folders included.
        return FolderAccess::unrestricted(fn (): int => $this->purgeOldTrashOfAll($days));
    }

    private function purgeOldTrashOfAll(?int $days): int
    {
        $days ??= $this->settings->trashPeriod()->value;
        if ($days <= 0) {
            return 0;
        }
        $cutoff = now()->subDays($days);
        $count = 0;
        foreach (Note::onlyTrashed()->where('deleted_at', '<', $cutoff)->get() as $note) {
            $note->forceDelete();
            $count++;
        }
        foreach (Folder::onlyTrashed()->where('deleted_at', '<', $cutoff)->get() as $folder) {
            // Notes that have been in the trash for a shorter time only lose the folder.
            Note::withTrashed()->where('folder_id', $folder->id)->update(['folder_id' => null]);
            $folder->forceDelete();
            $count++;
        }
        if ($count > 0) {
            $this->pruneFiles();
        }

        return $count;
    }

    /**
     * Empties the trash – as far as the person may: what they cannot see or
     * may only read stays for its owner (App\Services\Access\FolderAccess).
     *
     * @return int number of notes and top-level trashed folders
     */
    public function emptyTrash(): int
    {
        $count = 0;
        foreach (Note::onlyTrashed()->get() as $note) {
            if (Gate::allows('forceDelete', $note)) {
                $note->forceDelete();
                $count++;
            }
        }
        $folders = Folder::onlyTrashed()->get(['id', 'trashed_with'])->filter(fn (Folder $folder): bool => Gate::allows('forceDelete', $folder));
        $count += $folders->whereNull('trashed_with')->count();
        Folder::onlyTrashed()->whereIn('id', $folders->pluck('id'))->forceDelete();
        $this->pruneFiles();

        return $count;
    }

    /**
     * Throws away images and attachments nothing points to any more. Freshly
     * uploaded ones are spared for a while: their reference may still sit in
     * an editor, unsaved.
     *
     * @return int number of files removed
     */
    public function pruneFiles(?int $graceMinutes = null): int
    {
        // A file is unused only if no note at all refers to it – also none the current person cannot see.
        return FolderAccess::unrestricted(fn (): int => $this->pruneUnusedFiles($graceMinutes));
    }

    private function pruneUnusedFiles(?int $graceMinutes): int
    {
        $graceMinutes ??= (int) config('notes.files.prune_grace_minutes');
        $used = $this->referencedFileIds();
        $removed = 0;
        StoredFile::where('created_at', '<', now()->subMinutes($graceMinutes))
            ->get()
            ->each(function (StoredFile $file) use ($used, &$removed): void {
                if (! isset($used[$file->id])) {
                    $file->purge();
                    $removed++;
                }
            });

        return $removed;
    }

    /** @return array<string, true> ids of every file a note (trashed too), version, template or PDF note references */
    public function referencedFileIds(): array
    {
        return FolderAccess::unrestricted(fn (): array => $this->collectReferencedFileIds());
    }

    /** @return array<string, true> */
    private function collectReferencedFileIds(): array
    {
        $used = [];
        $collect = function (string $markdown) use (&$used): void {
            foreach (Markdown::fileIds($markdown) as $id) {
                $used[$id] = true;
            }
        };
        Note::withTrashed()->select('markdown')->chunk(500, function (Collection $notes) use ($collect): void {
            $notes->each(fn (Note $note) => $collect($note->markdown));
        });
        Template::select(['id', 'markdown', 'structure'])->each(fn (Template $template) => $collect($template->allMarkdown()));
        // A version brought back must find its images and attachments still there.
        NoteVersion::select('markdown')->chunk(500, function (Collection $versions) use ($collect): void {
            $versions->each(fn (NoteVersion $version) => $collect($version->markdown));
        });
        foreach (Note::withTrashed()->pdfs()->pluck('pdf_file_id') as $id) {
            $used[$id] = true;
        }

        return $used;
    }
}
