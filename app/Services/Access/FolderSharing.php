<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\FolderAudience;
use App\Exceptions\AccessDenied;
use App\Models\Folder;
use App\Models\User;
use App\Services\Notes\Folders;
use Illuminate\Support\Facades\DB;

/**
 * Who sees a top-level folder: everyone, only its owner, or its owner and
 * chosen people – each reading or writing. Subfolders and notes go with it.
 *
 * The owner decides; a folder without owner (made before sharing existed, or
 * whose owner is gone) is decided by admins. Admins have no say over a
 * folder that is not theirs and not for everyone – they cannot even see it.
 */
final readonly class FolderSharing
{
    public function __construct(private FolderAccess $access) {}

    public function mayManage(User $user, Folder $folder): bool
    {
        if ($folder->parent_id !== null || ! $user->canWrite()) {
            return false;
        }

        return $folder->owner_id === $user->id || ($folder->owner_id === null && $user->isAdmin());
    }

    /**
     * @param  array<int, bool>  $members  user id => may write; ignored for everyone
     *
     * @throws AccessDenied
     */
    public function update(User $by, Folder $folder, FolderAudience $audience, array $members = []): void
    {
        if (! $this->mayManage($by, $folder)) {
            throw new AccessDenied(__('Wer diesen Ordner sieht, entscheidet die Person, der er gehört.'));
        }
        DB::transaction(function () use ($by, $folder, $audience, $members): void {
            // A folder that someone makes private becomes theirs.
            $folder->forceFill(['audience' => $audience, 'owner_id' => $folder->owner_id ?? $by->id])->saveQuietly();
            DB::table('folder_shares')->where('folder_id', $folder->id)->delete();
            if ($audience === FolderAudience::Restricted) {
                $others = User::whereIn('id', array_keys($members))->where('id', '!=', $folder->owner_id)->pluck('id');
                DB::table('folder_shares')->insert($others->map(fn (int $id): array => [
                    'folder_id' => $folder->id,
                    'user_id' => $id,
                    'can_write' => (bool) $members[$id],
                ])->all());
            }
        });
        $this->access->forget();
    }

    /**
     * A folder changes place: one that leaves the top level takes on its new
     * root's audience; one that comes up keeps the audience it had through its
     * old root – a private subfolder must not become visible to all on the way.
     */
    public function carryOver(Folder $folder, ?string $oldParentId): void
    {
        if ($folder->parent_id !== null) {
            if ($oldParentId === null) {
                DB::table('folder_shares')->where('folder_id', $folder->id)->delete();
                $folder->forceFill(['audience' => FolderAudience::Everyone])->saveQuietly();
            }
        } elseif ($oldParentId !== null) {
            $root = FolderAccess::unrestricted(fn (): ?Folder => Folder::withTrashed()->find($this->rootIdOf($oldParentId)));
            if ($root !== null) {
                $folder->forceFill(['audience' => $root->audience, 'owner_id' => $root->owner_id])->saveQuietly();
                $shares = DB::table('folder_shares')->where('folder_id', $root->id)->get(['user_id', 'can_write']);
                DB::table('folder_shares')->insert($shares->map(fn (object $share): array => [
                    'folder_id' => $folder->id,
                    'user_id' => $share->user_id,
                    'can_write' => $share->can_write,
                ])->all());
            }
        }
        $this->access->forget();
    }

    /**
     * Before an account goes: its restricted folders that others see pass to
     * one of them (a writing one first); those only it saw go with it – they
     * were private.
     */
    public function handOver(User $user, Folders $folders): void
    {
        FolderAccess::unrestricted(function () use ($user, $folders): void {
            foreach (Folder::withTrashed()->where('owner_id', $user->id)->whereNull('parent_id')->get() as $folder) {
                if (! $folder->isRestricted()) {
                    continue;
                }
                $heir = DB::table('folder_shares')->where('folder_id', $folder->id)->where('user_id', '!=', $user->id)
                    ->orderByDesc('can_write')->orderBy('user_id')->first(['user_id']);
                if ($heir === null) {
                    $folders->deleteForever($folder);

                    continue;
                }
                $folder->forceFill(['owner_id' => $heir->user_id])->saveQuietly();
                DB::table('folder_shares')->where('folder_id', $folder->id)->where('user_id', $heir->user_id)->delete();
            }
        });
        $this->access->forget();
    }

    /** @return list<array{id: int, name: string, write: bool}> who else sees the folder */
    public function members(Folder $folder): array
    {
        return array_values(DB::table('folder_shares')->join('users', 'users.id', '=', 'folder_shares.user_id')
            ->where('folder_id', $folder->id)->orderBy('users.name')
            ->get(['users.id', 'users.name', 'folder_shares.can_write'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name, 'write' => (bool) $row->can_write])
            ->all());
    }

    private function rootIdOf(string $folderId): string
    {
        $seen = [];
        while (($parent = DB::table('folders')->where('id', $folderId)->value('parent_id')) !== null && ! isset($seen[$folderId])) {
            $seen[$folderId] = true;
            $folderId = (string) $parent;
        }

        return $folderId;
    }
}
