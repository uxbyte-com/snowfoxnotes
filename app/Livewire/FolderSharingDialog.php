<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\FolderAudience;
use App\Exceptions\AccessDenied;
use App\Models\Folder;
use App\Models\User;
use App\Services\Access\FolderSharing;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Freigabe …" for a top-level folder: for everyone, only for me, or for
 * chosen people – each reading or writing (App\Services\Access\FolderSharing).
 * Opened from the folder's menu in the sidebar.
 */
final class FolderSharingDialog extends Component
{
    #[Locked]
    public ?string $folderId = null;

    /** 'everyone', 'private' (only me) or 'people'. */
    public string $mode = 'everyone';

    /** @var array<int|string, string> user id => '' (no access), 'read' or 'write' */
    public array $members = [];

    public ?string $error = null;

    #[On(Events::OPEN_SHARING)]
    public function open(FolderSharing $sharing, string $id): void
    {
        $folder = Folder::find($id);
        if ($folder === null || ! $sharing->mayManage($this->user(), $folder)) {
            return;
        }
        $this->folderId = $folder->id;
        $this->error = null;
        $this->members = [];
        foreach ($sharing->members($folder) as $member) {
            $this->members[$member['id']] = $member['write'] ? 'write' : 'read';
        }
        $this->mode = ! $folder->isRestricted() ? 'everyone' : ($this->members === [] ? 'private' : 'people');
    }

    public function close(): void
    {
        $this->reset('folderId', 'members', 'error');
    }

    public function save(FolderSharing $sharing): void
    {
        $folder = $this->folderId !== null ? Folder::find($this->folderId) : null;
        if ($folder === null) {
            $this->close();

            return;
        }
        $members = [];
        foreach ($this->members as $id => $level) {
            if (in_array($level, ['read', 'write'], true)) {
                $members[(int) $id] = $level === 'write';
            }
        }
        if ($this->mode === 'people' && $members === []) {
            $this->error = __('Wähle mindestens eine Person – oder „Nur für mich“.');

            return;
        }
        try {
            $sharing->update(
                $this->user(),
                $folder,
                $this->mode === 'everyone' ? FolderAudience::Everyone : FolderAudience::Restricted,
                $this->mode === 'people' ? $members : [],
            );
        } catch (AccessDenied $denied) {
            $this->error = $denied->getMessage();

            return;
        }
        $this->close();
        $this->dispatch(Events::TREE_CHANGED);
    }

    public function render(): View
    {
        $folder = $this->folderId !== null ? Folder::find($this->folderId) : null;

        return view('livewire.folder-sharing-dialog', [
            'folder' => $folder,
            'people' => $folder !== null ? User::where('id', '!=', $folder->owner_id ?? $this->user()->id)->orderBy('name')->get(['id', 'name', 'role']) : collect(),
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
