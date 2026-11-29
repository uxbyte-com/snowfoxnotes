<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Services\Notes\FolderTree;
use Illuminate\Database\Eloquent\Collection;

/**
 * What an export for another app takes: every note the person sees, without
 * the trash (App\Services\Access\FolderAccess filters on its own), and the
 * folders above them as names that work on every file system.
 */
final readonly class ExportCollection
{
    /**
     * @param  Collection<int, Note>  $notes  oldest first – a later note with the same name gets the number
     * @param  array<string, StoredFile>  $files  the complete files the notes use, by id
     */
    private function __construct(public FolderTree $tree, public Collection $notes, private array $files) {}

    public static function load(): self
    {
        $notes = Note::query()->with('labels')->orderBy('created_at')->orderBy('id')->get();
        $ids = [];
        foreach ($notes as $note) {
            foreach (self::fileIds($note) as $id) {
                $ids[$id] = true;
            }
        }
        // A file a private folder of someone else uses as well stays out – as in the backup.
        $access = app(FolderAccess::class);
        $files = [];
        foreach (array_chunk(array_keys($ids), 500) as $chunk) {
            foreach (StoredFile::query()->complete()->whereIn('id', $chunk)->get() as $file) {
                if ($access->canSeeFile($file->id)) {
                    $files[$file->id] = $file;
                }
            }
        }

        return new self(FolderTree::load(), $notes, $files);
    }

    /**
     * Each folder as a path of names – siblings with the same name get a number.
     *
     * @param  list<string>  $reserved  names taken at the top level already
     * @return array<string, list<string>> folder id => names from the top level down
     */
    public function folderPaths(array $reserved = []): array
    {
        $paths = [];
        $this->walk(null, [], array_fill_keys(array_map(mb_strtolower(...), $reserved), true), $paths);

        return $paths;
    }

    /**
     * @param  list<string>  $above
     * @param  array<string, true>  $taken
     * @param  array<string, list<string>>  $paths
     */
    private function walk(?string $parentId, array $above, array $taken, array &$paths): void
    {
        foreach ($this->tree->childrenOf($parentId) as $folder) {
            $paths[$folder->id] = [...$above, self::unique(NoteExporter::segment($folder->name, __('Ordner [eins]')), $taken)];
            $this->walk($folder->id, $paths[$folder->id], [], $paths);
        }
    }

    /** The note's folder, if the export knows it – otherwise the note sits at the top. */
    public function folderOf(Note $note): ?Folder
    {
        return $this->tree->find($note->folder_id);
    }

    /**
     * The files a note shows or links to, in their order – the PDF of a PDF note first.
     *
     * @return list<StoredFile>
     */
    public function filesOf(Note $note): array
    {
        return array_values(array_filter(array_map(fn (string $id): ?StoredFile => $this->files[$id] ?? null, self::fileIds($note))));
    }

    /** A file the export carries – null if it is missing or not complete. */
    public function file(string $id): ?StoredFile
    {
        return $this->files[$id] ?? null;
    }

    /** @return list<string> */
    private static function fileIds(Note $note): array
    {
        preg_match_all('/\]\((?:bild|datei):([\w-]+)\)/', $note->markdown, $m);

        return array_values(array_unique([...($note->pdf_file_id !== null ? [$note->pdf_file_id] : []), ...$m[1]]));
    }

    /**
     * $name, or with a number if it is taken – case does not count, as on Windows and macOS.
     *
     * @param  array<string, true>  $taken  lower-cased names, the new one is added
     */
    public static function unique(string $name, array &$taken, string $extension = ''): string
    {
        $unique = $name;
        for ($i = 2; isset($taken[mb_strtolower($unique.$extension)]); $i++) {
            $unique = $name.' ('.$i.')';
        }
        $taken[mb_strtolower($unique.$extension)] = true;

        return $unique;
    }
}
