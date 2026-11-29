<?php

declare(strict_types=1);

namespace App\Services\Offline;

use App\Enums\SyncStatus;
use App\Enums\VersionReason;
use App\Exceptions\AccessDenied;
use App\Models\Note;
use App\Services\Access\FolderAccess;
use App\Services\Notes\Notes;
use App\Services\Notes\Versions;

/**
 * Takes over what a device wrote offline.
 *
 * One entry per note, with the revision it was written on. If that still
 * holds, the change applies. Otherwise the server wins – the offline version
 * is stored as a version so nothing gets lost. The same when the note's
 * folder is only shared for reading since.
 *
 * One note that cannot go in never stops the others.
 */
final readonly class OfflineSync
{
    public function __construct(private Notes $notes, private Versions $versions, private FolderAccess $access) {}

    /**
     * @param  list<OfflineChange>  $changes
     * @return list<array{id:string, status:string, revision?:int}>
     */
    public function apply(array $changes): array
    {
        return array_map(fn (OfflineChange $change): array => $this->applyOne($change), $changes);
    }

    /** @return array{id:string, status:string, revision?:int} */
    private function applyOne(OfflineChange $change): array
    {
        $note = Note::withTrashed()->find($change->id);

        if ($note === null) {
            // Gone for good – or in a folder this account cannot see, whose id must not be taken twice.
            if (! $change->created || FolderAccess::unrestricted(fn (): bool => Note::withTrashed()->whereKey($change->id)->exists())) {
                // Deleted for good meanwhile – nothing left to attach it to.
                return $this->result($change->id, SyncStatus::Missing);
            }
            $folderId = $this->folderForNew($change->folderId);
            if ($folderId === false) {
                return $this->result($change->id, SyncStatus::Missing);
            }
            try {
                $note = $this->notes->create($folderId, $change->title, $change->markdown, $change->tags ?? [], $change->id);
            } catch (AccessDenied) {
                return $this->result($change->id, SyncStatus::Missing);
            }

            return $this->result($note->id, SyncStatus::Created, $note->revision);
        }
        if ($note->title === $change->title && $note->markdown === $change->markdown) {
            return $this->result($note->id, SyncStatus::Applied, $note->revision);
        }
        // Moved on meanwhile – or shared only for reading since: what the device wrote waits in the history.
        if ($note->trashed() || $change->base !== $note->revision || ! $this->access->canWrite($note->folder_id)) {
            // Stamped with now, not with when it was written offline: the history
            // keeps only the newest versions, and an older stamp would be trimmed
            // away in the very same call after a busy day online.
            $this->versions->store($note, $change->title, $change->markdown, now(), VersionReason::Offline);

            return $this->result($note->id, SyncStatus::Conflict, $note->revision);
        }
        $this->notes->updateContent($note, markdown: $change->markdown, title: $change->title);
        if ($change->tags !== null) {
            $note->syncTags($change->tags);
        }

        return $this->result($note->id, SyncStatus::Applied, $note->refresh()->revision);
    }

    /**
     * Where a note written offline goes: its folder – or, when that is gone or
     * no longer open for writing, the top level, as long as that does not
     * show it to more people. False: nowhere.
     */
    private function folderForNew(?string $folderId): string|false|null
    {
        if ($this->access->canWrite($folderId)) {
            return $folderId;
        }
        $view = $this->access->current();

        return $view === null || $view->audienceOf($folderId) === $view->audienceOf(null) ? null : false;
    }

    /** @return array{id:string, status:string, revision?:int} */
    private function result(string $id, SyncStatus $status, ?int $revision = null): array
    {
        return ['id' => $id, 'status' => $status->value] + ($revision !== null ? ['revision' => $revision] : []);
    }
}
