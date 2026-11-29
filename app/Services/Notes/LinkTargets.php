<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Note;
use App\Services\Search\Search;
use Illuminate\Database\Eloquent\Builder;

/** Notes to link to from the editor's link dialog – title matches first, then the rest. */
final readonly class LinkTargets
{
    private const CANDIDATES = 60;

    private const RESULTS = 30;

    public function __construct(private Search $search) {}

    /** @return list<array{id:string, title:string, path:string}> */
    public function find(string $query, string $exceptNoteId): array
    {
        $query = trim($query);
        $notes = Note::query()
            ->where('id', '!=', $exceptNoteId)
            ->with('folder')
            ->when($query !== '', fn (Builder $builder) => $builder->where(fn (Builder $where) => $where
                ->whereIn('id', $this->search->matchingIds($query, self::CANDIDATES) ?? [])
                ->orWhere('title', 'like', '%'.$query.'%')))
            ->orderByDesc('updated_at')
            ->limit(self::CANDIDATES)
            ->get();
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $notes = $notes->sortBy(function (Note $note) use ($needle): int {
                $title = mb_strtolower($note->title);

                return str_starts_with($title, $needle) ? 0 : (str_contains($title, $needle) ? 1 : 2);
            })->values();
        }

        return array_values($notes->take(self::RESULTS)->map(fn (Note $note): array => [
            'id' => $note->id,
            'title' => $note->displayTitle(),
            'path' => $note->folder->name ?? '',
        ])->all());
    }
}
