<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\Folder;
use App\Services\Access\FolderAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Folders the signed-in account may not see do not exist for it (App\Services\Access\FolderAccess).
 *
 * @implements Scope<Folder>
 */
final class VisibleFolders implements Scope
{
    /**
     * @param  Builder<covariant Folder>  $builder
     * @param  Folder  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $view = app(FolderAccess::class)->current();
        if ($view !== null) {
            $builder->whereIn($model->qualifyColumn('id'), $view->visibleFolderIds());
        }
    }
}
