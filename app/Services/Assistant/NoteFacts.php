<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\OcrStatus;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Notes\FolderTree;
use App\Services\Ocr\OcrQueue;
use App\Support\Format;
use Illuminate\Support\Collection;

/** How notes, folders and PDF pages are described to the model – one line each, in the current language. */
final readonly class NoteFacts
{
    public function __construct(private OcrQueue $ocr) {}

    /**
     * All folders, loaded once per prompt or tool run for folderPath(). Trashed
     * ones are included because a live folder's path still names a trashed parent.
     */
    public function folderTree(): FolderTree
    {
        return FolderTree::loadWithTrashed();
    }

    /** The folder's full path; the top level for none and for a trashed or unknown folder. */
    public function folderPath(FolderTree $folders, ?string $folderId): string
    {
        $folder = $folders->find($folderId);

        return $folder !== null && ! $folder->trashed() ? $folders->path($folder->id) : __('Oberste Ebene');
    }

    public function noteLine(Note $note, FolderTree $folders): string
    {
        $tags = $note->tags();

        return implode(' | ', array_filter([
            'id: '.$note->id,
            __('titel: :title', ['title' => $this->title($note)]),
            __('ordner: :path', ['path' => $this->folderPath($folders, $note->folder_id)]),
            $tags !== [] ? 'labels: '.implode(', ', $tags) : null,
            $note->date !== null ? __('datum: :date', ['date' => $note->date]) : null,
            __('geändert: :date', ['date' => $note->updated_at?->format('Y-m-d')]),
            $note->isPdf() ? 'pdf: '.Format::count((int) $note->pdf_pages, 'Seite', 'Seiten') : null,
        ]));
    }

    /** The title, or – for a note without one – `$untitled` ("(ohne Titel)" by default). */
    public function title(Note $note, ?string $untitled = null): string
    {
        return $note->title !== '' ? $note->title : ($untitled ?? __('(ohne Titel)'));
    }

    /** The state of a PDF's text – in one sentence for the model. */
    public function textState(?StoredFile $file): string
    {
        return match ($file?->text_status) {
            OcrStatus::Done => __('Text erkannt'),
            OcrStatus::Pending => $this->ocr->waitingFor($file),
            OcrStatus::Failed => __('Texterkennung fehlgeschlagen: :reason', ['reason' => $file->text_error ?? __('unbekannt')]),
            default => __('kein erkannter Text'),
        };
    }

    /**
     * Pages as text blocks, cut off once `$limit` bytes are reached.
     *
     * @param  Collection<int, string>  $pages  page => text
     */
    public function pagesText(Collection $pages, int $limit): string
    {
        $out = '';
        foreach ($pages as $page => $text) {
            $block = __('--- Seite :page ---', ['page' => $page])."\n".($text !== '' ? $text : __('(kein Text auf dieser Seite)'))."\n";
            if ($out !== '' && strlen($out) + strlen($block) > $limit) {
                $out .= __('(… gekürzt nach Seite :page)', ['page' => $page - 1])."\n";
                break;
            }
            $out .= mb_strcut($block, 0, $limit);
        }

        return rtrim($out);
    }
}
