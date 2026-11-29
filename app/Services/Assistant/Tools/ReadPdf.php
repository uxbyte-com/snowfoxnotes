<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Enums\OcrStatus;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Search\PdfPages;

final readonly class ReadPdf implements Tool
{
    private const SEARCH_HITS = 6;

    private const SEARCH_TEXT_LIMIT = 24000;

    private const RANGE_TEXT_LIMIT = 30000;

    /** Pages per range when the model gives no end. */
    private const DEFAULT_RANGE = 10;

    private const MAX_RANGE = 30;

    public function __construct(private NoteFacts $facts, private PdfPages $pdfPages) {}

    public function name(): string
    {
        return 'readPdf';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Liest den erkannten Text eines PDFs seitenweise – eines PDF-Dokuments oder eines PDF-Anhangs einer Notiz. Mit query nur die Seiten, auf denen alle Wörter stehen; sonst die Seiten von fromPage bis toPage.'),
            'parameters' => Schema::object([
                'noteId' => Schema::string(__('id der Notiz (PDF-Dokument oder Notiz mit PDF-Anhang)')),
                'fileId' => Schema::string(__('id des PDF-Anhangs, nur nötig, wenn eine Notiz mehrere PDFs trägt')),
                'query' => Schema::string(__('Suchbegriffe, optional')),
                'fromPage' => Schema::number(__('Erste Seite, Standard 1')),
                'toPage' => Schema::number(__('Letzte Seite, Standard fromPage + 9')),
            ], ['noteId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }
        $ids = $this->pdfPages->fileIdsOf($note);
        $fileId = $arguments->string('fileId');
        if ($fileId !== '' && ! in_array($fileId, $ids, true)) {
            return ToolRegistry::fail(__('Diese Datei gehört nicht zu der Notiz.'));
        }
        // The note's own PDF comes first.
        $file = StoredFile::whereIn('id', $fileId !== '' ? [$fileId] : $ids)
            ->whereNotNull('text_status')
            ->orderByRaw('id = ? DESC', [$note->pdf_file_id ?? ''])
            ->first();
        if ($file === null) {
            return __('Diese Notiz trägt kein PDF.');
        }
        $head = __('„:name“ (:state)', ['name' => $file->name, 'state' => $this->facts->textState($file)]);
        if ($file->text_status !== OcrStatus::Done && $file->text_pages === 0) {
            return __(':file – noch kein Text vorhanden.', ['file' => $head]);
        }
        $query = trim($arguments->string('query'));

        return $query !== '' ? $this->search($file, $head, $query) : $this->range($file, $head, $arguments);
    }

    private function search(StoredFile $file, string $head, string $query): string
    {
        $hits = $this->pdfPages->find($file->id, $query, self::SEARCH_HITS);
        if ($hits === []) {
            return __(':file: Kein Treffer für „:query“.', ['file' => $head, 'query' => $query]);
        }
        $pages = collect($hits)->mapWithKeys(fn (array $hit): array => [$hit['page'] => $hit['text']]);

        return __(':file, Seiten mit „:query“:', ['file' => $head, 'query' => $query])."\n".$this->facts->pagesText($pages, self::SEARCH_TEXT_LIMIT);
    }

    private function range(StoredFile $file, string $head, ToolArguments $arguments): string
    {
        $from = max(1, $arguments->int('fromPage', 1));
        $to = $arguments->hasNumber('toPage') ? max($from, $arguments->int('toPage', $from)) : $from + self::DEFAULT_RANGE - 1;
        $pages = $this->pdfPages->pages($file->id, $from, min($to, $from + self::MAX_RANGE - 1));
        if ($pages->isEmpty()) {
            return __(':file: Keine Seiten in diesem Bereich.', ['file' => $head]);
        }

        return $head."\n".$this->facts->pagesText($pages, self::RANGE_TEXT_LIMIT);
    }
}
