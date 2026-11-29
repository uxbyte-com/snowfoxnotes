<?php

declare(strict_types=1);

namespace App\Services\Offline;

use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Notes\FolderTree;
use App\Support\Text\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The copy a device fetches for the road: the marked notes (directly or via
 * their folders), all folders, and the files the notes need.
 */
final readonly class OfflinePackageBuilder
{
    /** Upper bound per package – a phone is no archive. With "everything" a bit more generous. */
    public const MAX_NOTES = 2000;

    public const MAX_NOTES_ALL = 5000;

    /**
     * @param  list<string>  $noteIds
     * @param  list<string>  $folderIds  marked folders – their subfolders come along
     * @return array<string, mixed> the package as resources/js/offline/types.ts (OfflinePackage) expects it
     */
    public function build(array $noteIds, array $folderIds, bool $everything): array
    {
        $tree = FolderTree::load();
        $limit = $everything ? self::MAX_NOTES_ALL : self::MAX_NOTES;
        $folders = $tree->withDescendants($folderIds);
        $notes = Note::with(['labels', 'pdf'])
            ->when(! $everything, fn (Builder $query) => $query->where(
                fn (Builder $where) => $where->whereIn('id', $noteIds)->orWhereIn('folder_id', $folders),
            ))
            ->orderByDesc('updated_at')
            ->limit($limit + 1)
            ->get();
        // More than allowed: take the most recently changed ones and say so.
        $truncated = $notes->count() > $limit;
        $notes = $notes->take($limit);
        $files = StoredFile::whereIn('id', $this->fileIdsOf($notes))->complete()->get()->keyBy('id');

        return [
            'notes' => $notes->map(fn (Note $note): array => $this->describeNote($note, $files, $tree))->values(),
            'folders' => $tree->all()->map(fn (Folder $folder): array => [
                'id' => $folder->id,
                'parentId' => $folder->parent_id,
                'name' => $folder->name,
                'color' => $folder->colorValue(),
                'icon' => $folder->iconName(),
            ])->values(),
            'covered' => $notes->pluck('id')->values(),
            'files' => $files->map(fn (StoredFile $file): string => $file->url())->values(),
            'bytes' => (int) $files->sum('size'),
            'truncated' => $truncated,
        ];
    }

    /**
     * How large "everything offline" would be – before someone switches it on.
     * Notes themselves are small; images, attachments and PDFs weigh in.
     *
     * @return array{notes:int, files:int, bytes:int, limit:int}
     */
    public function scope(): array
    {
        $fileIds = [];
        Note::select(['markdown', 'pdf_file_id'])->chunk(500, function (Collection $chunk) use (&$fileIds): void {
            foreach ($this->fileIdsOf($chunk) as $id) {
                $fileIds[$id] = true;
            }
        });
        $files = StoredFile::whereIn('id', array_keys($fileIds))->complete();

        return [
            'notes' => Note::query()->count(),
            'files' => (clone $files)->count(),
            'bytes' => (int) $files->sum('size'),
            'limit' => self::MAX_NOTES_ALL,
        ];
    }

    /**
     * @param  iterable<Note>  $notes
     * @return list<string>
     */
    private function fileIdsOf(iterable $notes): array
    {
        $ids = [];
        foreach ($notes as $note) {
            foreach ($this->embeddedFileIds($note) as $id) {
                $ids[$id] = true;
            }
            if ($note->pdf_file_id !== null) {
                $ids[$note->pdf_file_id] = true;
            }
        }

        return array_keys($ids);
    }

    /** @return list<string> images and attachments referenced in the text */
    private function embeddedFileIds(Note $note): array
    {
        return Markdown::fileIds($note->markdown);
    }

    /**
     * @param  \Illuminate\Support\Collection<string, StoredFile>  $files
     * @return array<string, mixed>
     */
    private function describeNote(Note $note, \Illuminate\Support\Collection $files, FolderTree $tree): array
    {
        $pdf = $note->pdf_file_id !== null ? $files->get($note->pdf_file_id) : null;

        return [
            'id' => $note->id,
            'title' => $note->title,
            'markdown' => $note->markdown,
            'tags' => $note->tags(),
            'folderId' => $note->folder_id,
            'folderPath' => $tree->path($note->folder_id),
            'author' => $note->author,
            'pinned' => $note->pinned,
            'revision' => $note->revision,
            'createdAt' => $note->created_at?->getTimestampMs() ?? 0,
            'updatedAt' => $note->updated_at?->getTimestampMs() ?? 0,
            'files' => $this->describeFiles($this->embeddedFileIds($note), $files),
            'pdf' => $pdf !== null ? ['fileId' => $pdf->id, 'name' => $pdf->name, 'pages' => (int) $note->pdf_pages] : null,
        ];
    }

    /**
     * What the device needs to know about the files in a note's text.
     *
     * @param  list<string>  $ids
     * @param  \Illuminate\Support\Collection<string, StoredFile>  $files
     * @return array<string, array{kind:string, name:string, mime:string, size:int, width:int|null, height:int|null}>
     */
    private function describeFiles(array $ids, \Illuminate\Support\Collection $files): array
    {
        $described = [];
        foreach ($ids as $id) {
            $file = $files->get($id);
            if ($file !== null) {
                $described[$id] = [
                    'kind' => $file->kind->value,
                    'name' => $file->name,
                    'mime' => $file->mime,
                    'size' => $file->size,
                    'width' => $file->width,
                    'height' => $file->height,
                ];
            }
        }

        return $described;
    }
}
