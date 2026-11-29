<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Enums\DragKind;
use App\Models\Note;
use App\Services\Access\FolderAccess;
use App\Services\Search\PdfPages;
use App\Support\Text\Folding;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** A note in the list: title, date, preview or search hit, location and labels. */
final class NoteCard extends Component
{
    /** Preview length; when searching, longer so the excerpt can find the match. */
    private const PREVIEW_LENGTH = 90;

    private const SEARCH_PREVIEW_LENGTH = 4000;

    public readonly string $term;

    public readonly string $plain;

    /** @var array{fileId:string, name:string, page:int, excerpt:string}|null */
    public readonly ?array $pdfHit;

    /**
     * @param  array<string, array{label:string, color:string}>  $folderPaths
     */
    public function __construct(
        public readonly Note $note,
        public readonly string $search,
        public readonly bool $active,
        public readonly array $folderPaths,
        public readonly bool $showLocation,
        PdfPages $pdfPages,
    ) {
        $this->term = trim($search);
        $this->plain = $note->preview($this->term !== '' ? self::SEARCH_PREVIEW_LENGTH : self::PREVIEW_LENGTH);
        // When searching and the match is only in the PDF, show the page.
        $onlyInPdf = $this->term !== ''
            && ($note->isPdf() || ! str_contains(Folding::fold($note->title.' '.$this->plain), Folding::fold($this->term)));
        $this->pdfHit = $onlyInPdf ? $pdfPages->locate($note, $this->term) : null;
    }

    /** @return array{label:string, color:string}|null */
    public function location(): ?array
    {
        return $this->note->folder_id !== null ? ($this->folderPaths[$this->note->folder_id] ?? null) : null;
    }

    /** @return array{id:string, pinned:bool, deleted:bool, folderId:?string, title:string, pdf:bool, writable:bool} for the context menu */
    public function menu(): array
    {
        return [
            'id' => $this->note->id,
            'pinned' => $this->note->pinned,
            'deleted' => $this->note->trashed(),
            'folderId' => $this->note->folder_id,
            'title' => $this->note->displayTitle(),
            'pdf' => $this->note->isPdf(),
            // In a folder shared only for reading the menu offers what reading allows.
            'writable' => app(FolderAccess::class)->canWrite($this->note->folder_id),
        ];
    }

    /** @return array{kind:'note', id:string, label:string, parent:?string, deleted:bool} for dragging */
    public function dragData(): array
    {
        return [
            'kind' => DragKind::Note->value,
            'id' => $this->note->id,
            'label' => $this->note->displayTitle(),
            'parent' => $this->note->folder_id,
            'deleted' => $this->note->trashed(),
        ];
    }

    public function render(): View
    {
        return view('components.note-card');
    }
}
