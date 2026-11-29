<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\NoteSort;
use App\Enums\SelectionKind;
use App\Models\Note;
use App\Services\Search\Search;
use App\Support\Selection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The notes of a list view – filtered by the search, sorted, pinned ones first. */
final readonly class NoteListing
{
    private const LIMIT = 1000;

    public function __construct(private Search $search) {}

    /**
     * @param  bool  $everywhere  search all notes instead of only the selected view
     * @return Collection<int, Note>
     */
    public function notes(Selection $selection, string $search, bool $everywhere, NoteSort $sort): Collection
    {
        $searching = trim($search) !== '';
        $scope = $searching && $everywhere ? new Selection(SelectionKind::All) : $selection;
        $inTrash = $scope->is(SelectionKind::Trash);
        $query = $scope->notes()->with(['labels', 'folder']);

        if ($searching) {
            // The trash has no index – it is simply searched through.
            $inTrash
                ? $query->where(fn (Builder $where) => Search::whereContains(Search::whereContains($where, 'title', $search), 'markdown', $search, 'or'))
                : $query->whereIn('id', $this->search->matchingIds($search, self::LIMIT) ?? []);
        }

        $query->orderByDesc('pinned');
        match ($sort) {
            NoteSort::Created => $query->orderByDesc('created_at'),
            NoteSort::Title => $query->orderByRaw("lower(case when trim(title) = '' then markdown else title end)"),
            NoteSort::Updated => $query->orderByDesc($inTrash ? 'deleted_at' : 'updated_at'),
        };

        return $query->limit(self::LIMIT)->get();
    }
}
