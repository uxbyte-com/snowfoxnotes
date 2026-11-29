<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\Label;
use App\Models\Note;
use App\Services\Access\FolderAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * A label that only notes in folders the account cannot see carry would give
 * away more than it should ("Bewerbung") – it does not exist for that account.
 * Labels on no note at all are for everyone.
 *
 * @implements Scope<Label>
 */
final class VisibleLabels implements Scope
{
    /**
     * @param  Builder<covariant Label>  $builder
     * @param  Label  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (app(FolderAccess::class)->current() === null) {
            return;
        }
        $builder->where(fn (Builder $where) => $where
            ->whereHas('notes', fn (Builder $notes) => $notes->withoutGlobalScope(SoftDeletingScope::class))
            ->orWhereDoesntHave('notes', fn (Builder $notes) => $notes->withoutGlobalScopes([VisibleNotes::class, SoftDeletingScope::class])));
    }
}
