<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Assistant\NoteFacts;
use App\Services\Assistant\Tool;
use App\Services\Assistant\ToolArguments;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\FolderTree;
use App\Services\Search\PdfPages;
use App\Support\Format;
use App\Support\Text\Markdown;

final readonly class ReadNote implements Tool
{
    /** Bytes of PDF text shown with the note; more via readPdf. */
    private const PDF_TEXT_LIMIT = 12000;

    private const LINKED_NOTES = 20;

    public function __construct(private NoteFacts $facts, private PdfPages $pdfPages) {}

    public function name(): string
    {
        return 'readNote';
    }

    public function writes(): bool
    {
        return false;
    }

    public function definition(): array
    {
        return [
            'description' => __('Liefert den vollständigen Markdown-Inhalt einer Notiz. Bei einem PDF-Dokument den Anfang des erkannten Textes; angehängte PDFs werden aufgelistet.'),
            'parameters' => Schema::object(['noteId' => Schema::string(__('id der Notiz'))], ['noteId']),
        ];
    }

    public function evaluate(ToolArguments $arguments): string
    {
        $note = Note::find($arguments->string('noteId'));
        if ($note === null) {
            return ToolRegistry::fail(__('Es gibt keine Notiz mit dieser id.'));
        }
        $tree = $this->facts->folderTree();
        $parts = [$this->facts->noteLine($note, $tree), '---'];
        if ($note->pdf_file_id !== null) {
            array_push($parts, ...$this->pdfDocument($note, $note->pdf_file_id));
        } else {
            $parts[] = $note->markdown !== '' ? $note->markdown : __('(leer)');
        }
        array_push($parts, ...$this->attachedPdfs($note));
        if ($note->isPdf()) {
            array_push($parts, ...$this->linkingNotes($note, $tree));
        }

        return implode("\n", $parts);
    }

    /** @return list<string> */
    private function pdfDocument(Note $note, string $fileId): array
    {
        $file = StoredFile::find($fileId);
        $parts = [__('Dies ist ein PDF-Dokument („:name“, :pages, :state).', [
            'name' => $file->name ?? 'PDF',
            'pages' => Format::count((int) $note->pdf_pages, 'Seite', 'Seiten'),
            'state' => $this->facts->textState($file),
        ])];
        $pages = $this->pdfPages->pages($fileId);
        if ($pages->isNotEmpty()) {
            $parts[] = $this->facts->pagesText($pages, self::PDF_TEXT_LIMIT);
            if ($pages->count() > 1) {
                $parts[] = __('(Für gezielte Stellen readPdf mit query, für weitere Seiten readPdf mit fromPage/toPage.)');
            }
        }
        if ($note->markdown !== '') {
            $parts[] = __('Notiztext dazu:')."\n".$note->markdown;
        }

        return $parts;
    }

    /** @return list<string> */
    private function attachedPdfs(Note $note): array
    {
        $attached = StoredFile::whereIn('id', Markdown::attachmentIds($note->markdown))->whereNotNull('text_status')->get();
        if ($attached->isEmpty()) {
            return [];
        }

        return [
            "\n".__('Angehängte PDFs (Text über readPdf mit noteId und fileId):'),
            ...$attached->map(fn (StoredFile $file): string => '- '.$file->name.' | fileId: '.$file->id.' | '.$this->facts->textState($file))->all(),
        ];
    }

    /** @return list<string> */
    private function linkingNotes(Note $pdf, FolderTree $tree): array
    {
        $linked = Note::query()->linkingTo($pdf->id)->limit(self::LINKED_NOTES)->get();
        if ($linked->isEmpty()) {
            return [];
        }

        return [
            "\n".__('Notizen, die auf dieses PDF verweisen:'),
            ...$linked->map(fn (Note $other): string => '- '.$this->facts->noteLine($other, $tree))->all(),
        ];
    }
}
