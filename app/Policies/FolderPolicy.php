<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;
use App\Services\Access\FolderAccess;
use Illuminate\Auth\Access\Response;

/**
 * What may be done to a folder: one shared only for reading cannot be renamed,
 * moved, filled with subfolders or trashed. The rules themselves are in
 * App\Services\Access\FolderAccess, and App\Services\Notes\Folders asks here
 * before every change. Sorting asks nobody – that is everyone's own business.
 * Guests are console and queue: nobody signed in has no limits.
 */
final readonly class FolderPolicy
{
    public function __construct(private FolderAccess $access) {}

    public function create(?User $user, ?string $parentId = null): bool
    {
        return $this->access->userCanWrite($user, $parentId);
    }

    public function update(?User $user, Folder $folder): bool
    {
        return $this->access->userCanWrite($user, $folder->id);
    }

    public function delete(?User $user, Folder $folder): bool
    {
        return $this->update($user, $folder);
    }

    public function restore(?User $user, Folder $folder): bool
    {
        return $this->update($user, $folder);
    }

    public function forceDelete(?User $user, Folder $folder): bool
    {
        return $this->update($user, $folder);
    }

    /**
     * Into another folder it takes that one's audience, so only the owner may
     * let others see it. To the top level it keeps who saw it
     * (App\Services\Access\FolderSharing::carryOver).
     */
    public function move(?User $user, Folder $folder, ?string $parentId): Response
    {
        if (! $this->update($user, $folder) || ! $this->create($user, $parentId)) {
            return Response::deny();
        }

        return $parentId === null || $this->access->userMayMove($user, $folder->id, $parentId)
            ? Response::allow()
            : Response::deny(__('Nur wem der Ordner gehört, entscheidet, wer ihn sieht – an diesem Ort sähen ihn andere.'));
    }
}
