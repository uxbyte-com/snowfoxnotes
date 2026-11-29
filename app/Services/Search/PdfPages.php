<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Models\FilePage;
use App\Models\Note;
use App\Models\StoredFile;
use App\Support\Text\Excerpt;
use App\Support\Text\Folding;
use App\Support\Text\Markdown;
use App\Support\Text\Words;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reading the recognised text of PDFs – page by page, for search, the
 * assistant and the note list.
 */
final readonly class PdfPages
{
    /** The search index takes at most this much PDF text per note. */
    private const PLAIN_TEXT_LIMIT = 2_000_000;

    /**
     * Pages of a file, page => text.
     *
     * @return Collection<int, string>
     */
    public function pages(string $fileId, int $from = 1, int $to = PHP_INT_MAX): Collection
    {
        /** @var Collection<int, string> */
        return FilePage::where('file_id', $fileId)
            ->whereBetween('page', [$from, $to])
            ->orderBy('page')
            ->pluck('text', 'page');
    }

    /**
     * The whole text of several files – for the search index.
     *
     * @param  list<string>  $fileIds
     */
    public function plain(array $fileIds): string
    {
        if ($fileIds === []) {
            return '';
        }
        $text = '';
        foreach (FilePage::whereIn('file_id', $fileIds)->orderBy('file_id')->orderBy('page')->cursor() as $page) {
            $text .= $page->text."\n";
            if (strlen($text) > self::PLAIN_TEXT_LIMIT) {
                break;
            }
        }

        return $text;
    }

    /**
     * Pages containing all words – most matches first.
     *
     * @return list<array{page:int, hits:int, text:string}>
     */
    public function find(string $fileId, string $query, int $limit = 8): array
    {
        $words = array_values(array_filter(array_map(Folding::fold(...), Words::of($query))));
        if ($words === []) {
            return [];
        }
        $found = [];
        foreach ($this->candidates($fileId, $query) as $page => $text) {
            $folded = Folding::fold($text);
            $hits = 0;
            foreach ($words as $word) {
                $count = substr_count($folded, $word);
                if ($count === 0) {
                    continue 2;
                }
                $hits += $count;
            }
            $found[] = ['page' => (int) $page, 'hits' => $hits, 'text' => $text];
        }
        usort($found, fn (array $a, array $b): int => $b['hits'] <=> $a['hits'] ?: $a['page'] <=> $b['page']);

        return array_slice($found, 0, $limit);
    }

    /**
     * PDFs of a note: its own and attached ones.
     *
     * @return list<string>
     */
    public function fileIdsOf(Note $note): array
    {
        $ids = Markdown::attachmentIds($note->markdown);
        if ($note->pdf_file_id !== null) {
            array_unshift($ids, $note->pdf_file_id);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Where a term occurs in the PDFs of a note: page and excerpt.
     *
     * @return array{fileId:string, name:string, page:int, excerpt:string}|null
     */
    public function locate(Note $note, string $query): ?array
    {
        $ids = $this->fileIdsOf($note);
        if ($ids === []) {
            return null;
        }
        // A PDF still waiting for its scans already has the text it carries.
        $recognised = StoredFile::whereIn('id', $ids)->whereNotNull('text_status')->pluck('name', 'id');
        foreach ($recognised as $id => $name) {
            $hit = $this->find((string) $id, $query, 1)[0] ?? null;
            if ($hit !== null) {
                return ['fileId' => (string) $id, 'name' => (string) $name, 'page' => $hit['page'], 'excerpt' => Excerpt::around($hit['text'], $query)];
            }
        }

        return null;
    }

    /**
     * Pre-selection in SQL by the longest word, so not every page has to go
     * through PHP. LIKE is case-sensitive for non-ASCII letters in SQLite,
     * hence the usual spellings.
     *
     * @return Collection<int, string>
     */
    private function candidates(string $fileId, string $query): Collection
    {
        $raw = Words::of($query);
        usort($raw, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $longest = $raw[0] ?? '';
        $variants = array_unique([$longest, mb_strtolower($longest), mb_strtoupper($longest), mb_convert_case($longest, MB_CASE_TITLE)]);

        /** @var Collection<int, string> */
        return FilePage::where('file_id', $fileId)
            ->where(function (Builder $where) use ($variants): void {
                foreach ($variants as $variant) {
                    // Words consist of letters, digits and "_" only – nothing to escape.
                    $where->orWhere('text', 'like', '%'.$variant.'%');
                }
            })
            ->orderBy('page')
            ->pluck('text', 'page');
    }
}
