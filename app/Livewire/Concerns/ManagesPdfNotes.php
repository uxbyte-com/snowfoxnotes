<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\Role;
use App\Livewire\Authorization\Allow;
use App\Livewire\Events;
use App\Models\Note;
use App\Services\Notes\PdfNotes;
use Livewire\Attributes\On;

/**
 * The panel next to an open PDF: thoughts from the quick field, new and
 * linked notes about it, the state of its text recognition.
 * Part of NoteEditor – uses its `editable()`.
 */
trait ManagesPdfNotes
{
    private const PDF_REMARK_LENGTH = 5000;

    /** A thought from the quick field next to the PDF. */
    public function addPdfRemark(PdfNotes $pdfNotes, string $text, int $page = 0): void
    {
        $pdf = $this->editablePdf();
        if ($pdf === null || trim($text) === '') {
            return;
        }
        $note = $pdfNotes->remark($pdf, mb_substr($text, 0, self::PDF_REMARK_LENGTH), max(0, $page));
        $this->dispatch(Events::TREE_CHANGED);
        $this->dispatch(Events::NOTE_SAVED, id: $note->id);
    }

    /** A new note about the PDF – it opens right away. */
    public function newPdfNote(PdfNotes $pdfNotes, int $page = 0): void
    {
        $pdf = $this->editablePdf();
        if ($pdf !== null) {
            $note = $pdfNotes->newNote($pdf, max(0, $page));
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::OPEN_NOTE, id: $note->id);
        }
    }

    public function linkPdfNote(PdfNotes $pdfNotes, string $noteId, int $page = 0): void
    {
        $pdf = $this->editablePdf();
        $other = Note::find($noteId);
        if ($pdf !== null && $other !== null) {
            $pdfNotes->link($pdf, $other, max(0, $page));
            $this->dispatch(Events::TREE_CHANGED);
            $this->dispatch(Events::NOTE_SAVED, id: $other->id);
        }
    }

    /** Text recognition made progress – show the state anew. */
    #[On(Events::PDF_TEXT_CHANGED)]
    #[Allow(Role::Reader)]
    public function pdfTextChanged(): void {}

    private function editablePdf(): ?Note
    {
        $note = $this->editable();

        return $note?->isPdf() ? $note : null;
    }
}
