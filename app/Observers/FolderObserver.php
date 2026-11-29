<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Folder;
use App\Services\Access\FolderAccess;
use Illuminate\Support\Facades\Auth;

/**
 * Who sees what changes with every folder that comes, moves or goes – the
 * access is worked out anew. A new folder belongs to whoever creates it.
 */
final readonly class FolderObserver
{
    public function __construct(private FolderAccess $access) {}

    public function creating(Folder $folder): void
    {
        $folder->owner_id ??= Auth::user()?->id;
    }

    public function saved(): void
    {
        $this->access->forget();
    }

    public function deleted(): void
    {
        $this->access->forget();
    }

    public function restored(): void
    {
        $this->access->forget();
    }
}
