<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Notes\FolderTree;
use App\Services\Search\PdfPages;

/** Describes the current state of the app to the model (German – it answers in German). */
final readonly class SystemPrompt
{
    /** Characters of the open note's Markdown included. */
    private const NOTE_LENGTH = 6000;

    private const PDF_CONTEXT_LIMIT = 8000;

    private const RULES = [
        'Nutze die Werkzeuge, statt Änderungen nur zu beschreiben. Erfinde niemals ids – hole sie über listFolders oder searchNotes.',
        'Inhalte sind Markdown. Beim Umformulieren updateNote mit dem vollständigen neuen Text aufrufen.',
        'Ein Block zum Aufdecken (Karteikarte) ist ein zugeklapptes Callout: „> [!spoiler]- Frage“, darunter die Antwort in Zeilen mit „> “. Fragst du jemanden ab, nenne erst nur die Frage und verrate die Antwort erst nach seinem Versuch.',
        'Ändernde Werkzeuge bestätigt der Nutzer selbst; du bekommst danach eine Rückmeldung. Beschreibe die Änderung knapp, statt den ganzen Text zu wiederholen.',
        'Nichts wird endgültig gelöscht – weder Notizen noch Ordner noch Dateien. Alles wandert höchstens in den Papierkorb; endgültig entfernt nur der Mensch.',
        'Zum Verschieben moveNote beziehungsweise moveFolder benutzen. Ohne parentId bzw. folderId landet das Ziel auf der obersten Ebene.',
        'PDFs sind Notizen mit einer Datei (oder Anhänge in Notizen). Ihr Text ist per Texterkennung erfasst: searchNotes findet ihn, readPdf liest ihn seitenweise. Nenne bei Antworten aus einem PDF die Seite („S. 4“).',
        'Notizen zu einem PDF verweisen mit [[pdf-notiz-id|Titel]] darauf. Wer eine Notiz zu einem PDF anlegt, setzt diesen Verweis an den Anfang, etwa „Zu [[id|Titel]], Seite 3“.',
    ];

    public function __construct(private NoteFacts $facts, private PdfPages $pdfPages) {}

    /**
     * @param  string|null  $currentNoteId  the note open in the editor
     * @param  int|null  $page  with a PDF open: the page in view
     */
    public function build(?string $currentNoteId, ?int $page, bool $mayWrite): string
    {
        $note = $currentNoteId !== null ? Note::find($currentNoteId) : null;
        $folders = Folder::orderBy('position')->get();
        $tree = $this->facts->folderTree();
        $labels = Label::names();

        return implode("\n", array_filter([
            'Du bist der AI-Assistant einer Notiz-App, die auf dem eigenen Server der Nutzer läuft. Antworte kurz, sachlich und auf Deutsch.',
            $mayWrite ? null : 'Dieses Konto darf nur lesen: Du kannst suchen, lesen und erklären, aber nichts anlegen, ändern oder verschieben. Sag das, wenn jemand darum bittet.',
            ...self::RULES,
            '',
            '## Ordner',
            $folders->isEmpty()
                ? '- (noch keine Ordner)'
                : $folders->map(fn (Folder $folder): string => '- '.$this->facts->folderPath($tree, $folder->id).' (id: '.$folder->id.')')->join("\n"),
            '',
            '## Labels',
            $labels !== [] ? implode(', ', $labels) : '(noch keine)',
            '',
            '## Gerade geöffnete Notiz',
            $note !== null ? $this->openNote($note, $tree, $page) : 'Keine Notiz geöffnet.',
        ], fn (?string $line): bool => $line !== null));
    }

    private function openNote(Note $note, FolderTree $tree, ?int $page): string
    {
        return implode("\n", array_filter([
            'id: '.$note->id,
            'titel: '.$this->facts->title($note),
            'ordner: '.$this->facts->folderPath($tree, $note->folder_id),
            ...($note->pdf_file_id !== null ? $this->openPdf($note, $note->pdf_file_id, $page) : [
                '```markdown',
                mb_substr($note->markdown, 0, self::NOTE_LENGTH) ?: '(leer)',
                '```',
            ]),
        ], fn (?string $line): bool => $line !== null));
    }

    /**
     * The open PDF: around the visible page, so "what does it say here?"
     * works without a tool call.
     *
     * @return list<string|null>
     */
    private function openPdf(Note $note, string $fileId, ?int $page): array
    {
        $file = StoredFile::find($fileId);
        $lines = [
            'art: PDF-Dokument „'.($file->name ?? 'PDF').'“, '.(int) $note->pdf_pages.' Seiten, '.$this->facts->textState($file),
            $page !== null ? 'Der Nutzer sieht gerade Seite '.$page.'.' : null,
        ];
        $from = max(1, ($page ?? 1) - 1);
        $pages = $this->pdfPages->pages($fileId, $from, $from + 2);
        if ($pages->isNotEmpty()) {
            $lines[] = 'Text um diese Stelle (weitere Seiten über readPdf):';
            $lines[] = $this->facts->pagesText($pages, self::PDF_CONTEXT_LIMIT);
        }

        return $lines;
    }
}
