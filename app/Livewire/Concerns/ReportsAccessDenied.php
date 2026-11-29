<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Exceptions\AccessDenied;
use App\Livewire\Events;
use Throwable;

/**
 * A change in a folder the person may only read (App\Services\Access\FolderAccess)
 * ends in a short notice instead of an error page. The menus hide such
 * actions already – this catches what slips through, a drag and drop say.
 */
trait ReportsAccessDenied
{
    /**
     * Livewire hands the arguments over by name – `$e` and `$stopPropagation`.
     * Under another name it would try to build a Throwable itself, fail, and
     * land here again with that failure, round and round.
     */
    public function exception(Throwable $e, callable $stopPropagation): void
    {
        if ($e instanceof AccessDenied) {
            $stopPropagation();
            $this->dispatch(Events::ACCESS_DENIED, message: $e->getMessage());
        }
    }
}
