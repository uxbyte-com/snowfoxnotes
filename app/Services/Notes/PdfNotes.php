<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\Language;
use App\Models\Note;
use App\Support\Text\Markdown;
use App\Support\Text\NoteLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Notes about a PDF.
 *
 * No separate relation is needed: a note belongs to a PDF when it links to it
 * with `[[pdf-id|title]]` – like any other link. That keeps the relation
 * visible in the text, it travels with every backup and Markdown export, and
 * the assistant understands it.
 *
 * Pages appear as "Seite 4" or "S. 4" in the text ("page 4", "p. 4" in
 * English); they become the jumps in the panel next to the PDF.
 *
 * The **companion note** collects thoughts from the quick field. It starts
 * with "Gedanken zu [[pdf-id|…]]" and is created with the first thought.
 *
 * The words are written in the current language and recognised in every
 * language – a note keeps the words it was created with.
 */
final readonly class PdfNotes
{
    private const PAGE_PATTERN = '/\b(?:S\.|Seiten?|p\.|pp\.|[Pp]ages?)\s*(\d{1,4})\b/u';

    private const RELATED_LIMIT = 50;

    private const PAGES_PER_NOTE = 12;

    private const EXCERPT_LENGTH = 220;

    public function __construct(private Notes $notes) {}

    /** "Zu [[id|Titel]], Seite 3" */
    public function linkLine(Note $pdf, int $page = 0): string
    {
        $link = NoteLinks::format($pdf->id, $pdf->displayTitle());

        return $page > 0 ? __('Zu :link, Seite :page', ['link' => $link, 'page' => $page]) : __('Zu :link', ['link' => $link]);
    }

    /**
     * All notes linking to the PDF – the companion note first.
     *
     * @return Collection<int, array{id:string, title:string, excerpt:string, pages:list<int>, companion:bool}>
     */
    public function related(Note $pdf): Collection
    {
        $companionId = $this->companion($pdf)?->id;
        $maxPage = max(1, (int) $pdf->pdf_pages);

        return Note::query()->linkingTo($pdf->id)
            ->orderByDesc('updated_at')
            ->limit(self::RELATED_LIMIT)
            ->get()
            ->sortBy(fn (Note $note): int => $note->id === $companionId ? 0 : 1, SORT_NUMERIC)
            ->map(fn (Note $note): array => $this->describe($note, $pdf, $note->id === $companionId, $maxPage))
            ->values();
    }

    public function companion(Note $pdf): ?Note
    {
        return Note::where(function (Builder $query) use ($pdf): void {
            foreach (self::companionPrefixes() as $prefix) {
                $query->orWhere('markdown', 'like', $prefix.'[['.$pdf->id.'|%');
            }
        })->orderBy('created_at')->first();
    }

    /** A thought from the quick field – lands in the companion note. */
    public function remark(Note $pdf, string $text, int $page = 0): Note
    {
        $entry = $page > 0 ? __('**S. :page** – :text', ['page' => $page, 'text' => trim($text)]) : trim($text);
        $note = $this->companion($pdf);
        if ($note === null) {
            $title = $pdf->displayTitle();

            return $this->notes->create(
                $pdf->folder_id,
                __('Gedanken zu :title', ['title' => $title]),
                __('Gedanken zu :title', ['title' => NoteLinks::format($pdf->id, $title)])."\n\n".$entry,
            );
        }
        $this->notes->append($note, $entry);

        return $note->fresh() ?? $note;
    }

    /** A new note about the PDF, starting at the page currently visible. */
    public function newNote(Note $pdf, int $page = 0): Note
    {
        return $this->notes->create($pdf->folder_id, '', $this->linkLine($pdf, $page)."\n\n");
    }

    public function link(Note $pdf, Note $other, int $page = 0): void
    {
        if ($other->id === $pdf->id || str_contains($other->markdown, '[['.$pdf->id.'|')) {
            return;
        }
        $this->notes->append($other, $this->linkLine($pdf, $page));
    }

    /** @return array{id:string, title:string, excerpt:string, pages:list<int>, companion:bool} */
    private function describe(Note $note, Note $pdf, bool $companion, int $maxPage): array
    {
        // The link itself is no preview – it only names the PDF.
        $prefixes = array_map(fn (string $prefix): string => preg_quote($prefix, '/'), [...self::companionPrefixes(), ...self::linkPrefixes()]);
        $text = preg_replace('/^(?:'.implode('|', $prefixes).')\[\['.preg_quote($pdf->id, '/').'\|[^\]]*\]\][^\n]*\n?/u', '', $note->markdown)
            ?? $note->markdown;
        preg_match_all(self::PAGE_PATTERN, $note->markdown, $matches);
        $pages = array_values(collect($matches[1])
            ->map(fn (string $page): int => (int) $page)
            ->filter(fn (int $page): bool => $page >= 1 && $page <= $maxPage)
            ->unique()
            ->sort()
            ->take(self::PAGES_PER_NOTE)
            ->all());

        return [
            'id' => $note->id,
            'title' => $note->displayTitle(),
            // For the companion note the newest counts – it stands at the bottom.
            'excerpt' => $companion ? $this->tail(Markdown::plainText($text, PHP_INT_MAX)) : Markdown::plainText($text, self::EXCERPT_LENGTH),
            'pages' => $pages,
            'companion' => $companion,
        ];
    }

    /** @return list<string> "Gedanken zu " in every language */
    private static function companionPrefixes(): array
    {
        return array_values(array_unique(array_map(
            fn (Language $language): string => __('Gedanken zu :title', ['title' => ''], $language->value),
            Language::cases(),
        )));
    }

    /** @return list<string> "Zu " in every language */
    private static function linkPrefixes(): array
    {
        return array_values(array_unique(array_map(
            fn (Language $language): string => __('Zu :link', ['link' => ''], $language->value),
            Language::cases(),
        )));
    }

    private function tail(string $text): string
    {
        return mb_strlen($text) > self::EXCERPT_LENGTH ? '…'.ltrim(mb_substr($text, -self::EXCERPT_LENGTH)) : $text;
    }
}
