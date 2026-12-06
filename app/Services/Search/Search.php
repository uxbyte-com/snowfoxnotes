<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Models\Note;
use App\Services\Access\FolderAccess;
use App\Support\Text\Excerpt;
use App\Support\Text\Markdown;
use App\Support\Text\Words;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Full-text search over FTS5, falling back to LIKE.
 *
 * Input is not handed to FTS5 as an expression but split into words and each
 * quoted – whoever types "Miete (alt)" means no syntax. The last word gets a
 * star so something is found while typing. The trash stays out.
 *
 * A singleton because whether the index exists is checked once per request.
 */
#[Singleton]
final class Search
{
    private const TABLE = 'notes_fts';

    private ?bool $available = null;

    public function __construct(private readonly PdfPages $pdfPages) {}

    /** Is the FTS5 index there? Missing on non-SQLite databases or before its migration ran. */
    public function available(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }
        try {
            $this->available = DB::getDriverName() === 'sqlite'
                && DB::selectOne("SELECT 1 AS ok FROM sqlite_master WHERE type = 'table' AND name = ?", [self::TABLE]) !== null;
        } catch (Throwable) {
            $this->available = false;
        }

        return $this->available;
    }

    /** Forgets the cached availability – after the index was created or dropped. */
    public function reset(): void
    {
        $this->available = null;
    }

    public function index(Note $note): void
    {
        if (! $this->available()) {
            return;
        }
        $this->forget($note->id);
        if ($note->trashed()) {
            return;
        }
        DB::insert('INSERT INTO notes_fts (note_id, title, body) VALUES (?, ?, ?)', [
            $note->id,
            $note->title,
            // Plus the recognised text of its PDFs – its own and attached ones.
            Markdown::plainText($note->markdown, PHP_INT_MAX).' '.implode(' ', $note->tags()).' '.implode(' ', $note->keywords()).' '.$this->pdfPages->plain($this->pdfPages->fileIdsOf($note)),
        ]);
    }

    public function forget(string $noteId): void
    {
        if ($this->available()) {
            DB::delete('DELETE FROM notes_fts WHERE note_id = ?', [$noteId]);
        }
    }

    /** Rebuilds the index from the notes – after an import. */
    public function rebuild(): void
    {
        if (! $this->available()) {
            return;
        }
        DB::delete('DELETE FROM notes_fts');
        // The index holds every note; who sees a match is decided when searching (App\Models\Scopes\VisibleNotes).
        FolderAccess::unrestricted(fn () => Note::with('labels')->chunk(200, function (Collection $notes): void {
            $notes->each(fn (Note $note) => $this->index($note));
        }));
    }

    /** The FTS5 expression for user input: quoted words, the last one as prefix. */
    public function ftsQuery(string $input): string
    {
        $words = Words::of($input);
        if ($words === []) {
            return '';
        }
        $last = count($words) - 1;
        $parts = [];
        foreach ($words as $index => $word) {
            $clean = str_replace('"', '', $word);
            $parts[] = $index === $last ? "\"{$clean}\"*" : "\"{$clean}\"";
        }

        return implode(' ', $parts);
    }

    /**
     * Ids of matching notes, best matches first.
     *
     * @return list<string>|null null when there is nothing to search for
     */
    public function matchingIds(string $input, int $limit = 500): ?array
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if ($this->available()) {
            $query = $this->ftsQuery($input);
            if ($query === '') {
                return [];
            }
            try {
                return self::noteIds(DB::table('notes_fts')
                    ->whereRaw('notes_fts MATCH ?', [$query])
                    // Only notes this account may see – before the limit, or private matches would crowd out the rest.
                    ->when(app(FolderAccess::class)->current() !== null, fn ($rows) => $rows->whereIn('note_id', Note::withTrashed()->select('notes.id')))
                    ->orderByRaw('rank')
                    ->limit($limit)
                    ->get(['note_id'])
                    ->all());
            } catch (Throwable) {
                // A query FTS5 does not like – continue with LIKE.
            }
        }

        return $this->likeIds($input, $limit);
    }

    /**
     * Matches with their excerpt – for the assistant's search and the link search.
     *
     * @return Collection<int, array{id:string,title:string,excerpt:string}>
     */
    public function search(string $input, int $limit = 20): Collection
    {
        $ids = $this->matchingIds($input, $limit) ?? [];
        $notes = Note::whereIn('id', $ids)->get()->keyBy('id');

        $matches = [];
        foreach ($ids as $id) {
            $note = $notes->get($id);
            if ($note !== null) {
                $matches[] = ['id' => $id, 'title' => $note->displayTitle(), 'excerpt' => $this->snippet($note, $input)];
            }
        }

        return collect($matches);
    }

    /** Where a note matched: in its text, otherwise in its PDFs – then with the page. */
    public function snippet(Note $note, string $input): string
    {
        if (! Excerpt::contains($note->markdown, $input)) {
            $hit = $this->pdfPages->locate($note, $input);
            if ($hit !== null) {
                return 'S. '.$hit['page'].': '.$hit['excerpt'];
            }
        }

        return Excerpt::around($note->markdown, $input);
    }

    /**
     * `column LIKE %input%` with `%`, `_` and `\` taken literally. SQLite has
     * no default escape character – without the ESCAPE clause "100%" finds nothing.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column  goes into the SQL as is – never user input
     * @param  'and'|'or'  $boolean
     * @return Builder<TModel>
     */
    public static function whereContains(Builder $query, string $column, string $input, string $boolean = 'and'): Builder
    {
        return $query->whereRaw($column." like ? escape '\\'", [self::likePattern($input)], $boolean);
    }

    /** `%input%` with `%`, `_` and `\` escaped for `LIKE … ESCAPE '\'`. */
    private static function likePattern(string $input): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $input).'%';
    }

    /** @return list<string> */
    private function likeIds(string $input, int $limit): array
    {
        return array_values(Note::query()
            ->where(fn (Builder $query) => self::whereContains(self::whereContains($query, 'title', $input), 'markdown', $input, 'or')
                ->orWhereHas('labels', fn (Builder $labels) => self::whereContains($labels, 'name', $input))
                ->orWhereIn('id', DB::table('note_keywords')->select('note_id')->where('dismissed', false)->whereRaw("keyword like ? escape '\\'", [self::likePattern($input)])))
            ->limit($limit)
            ->get(['id'])
            ->map(fn (Note $note): string => $note->id)
            ->all());
    }

    /**
     * The note ids of raw result rows, in their order.
     *
     * @param  array<mixed>  $rows
     * @return list<string>
     */
    private static function noteIds(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (is_object($row) && isset($row->note_id) && is_string($row->note_id)) {
                $ids[] = $row->note_id;
            }
        }

        return $ids;
    }
}
