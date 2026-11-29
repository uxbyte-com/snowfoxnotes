<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\Note;
use App\Services\Access\FolderAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Notes in folders the signed-in account may not see do not exist for it –
 * notes outside any folder are for everyone (App\Services\Access\FolderAccess).
 *
 * @implements Scope<Note>
 */
final class VisibleNotes implements Scope
{
    /**
     * @param  Builder<covariant Note>  $builder
     * @param  Note  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $view = app(FolderAccess::class)->current();
        if ($view === null) {
            return;
        }
        $column = $model->qualifyColumn('folder_id');
        $builder->where(fn (Builder $where): Builder => $where->whereNull($column)->orWhereIn($column, $view->visibleFolderIds()));
    }
}
