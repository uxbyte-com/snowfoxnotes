<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Note;
use App\Models\User;
use App\Services\Access\FolderAccess;
use Illuminate\Auth\Access\Response;

/**
 * What may be done to a note. It goes by the folder it lies in; the rules
 * themselves are in App\Services\Access\FolderAccess, and App\Services\Notes\Notes
 * asks here before every change. Guests are console and queue: nobody signed
 * in has no limits.
 */
final readonly class NotePolicy
{
    public function __construct(private FolderAccess $access) {}

    public function view(?User $user, Note $note): bool
    {
        return $this->access->userCanSee($user, $note->folder_id);
    }

    public function create(?User $user, ?string $folderId = null): bool
    {
        return $this->access->userCanWrite($user, $folderId);
    }

    public function update(?User $user, Note $note): bool
    {
        return $this->access->userCanWrite($user, $note->folder_id);
    }

    public function delete(?User $user, Note $note): bool
    {
        return $this->update($user, $note);
    }

    public function restore(?User $user, Note $note): bool
    {
        return $this->update($user, $note);
    }

    public function forceDelete(?User $user, Note $note): bool
    {
        return $this->update($user, $note);
    }

    /** Write access on both sides – and out of a restricted folder to other people only for its owner. */
    public function move(?User $user, Note $note, ?string $folderId): Response
    {
        if (! $this->update($user, $note) || ! $this->create($user, $folderId)) {
            return Response::deny();
        }

        return $this->access->userMayMove($user, $note->folder_id, $folderId)
            ? Response::allow()
            : Response::deny(__('Nur wem der Ordner gehört, entscheidet, wer ihn sieht – an diesem Ort sähen ihn andere.'));
    }
}
