<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Notes\FolderTree;

/**
 * A note as a Markdown file of its own: a short header from the metadata, and
 * images as data URLs so the file stays readable on its own.
 */
final readonly class NoteExporter
{
    /** Files up to this size travel into the file as data URL. */
    private const INLINE_LIMIT = 5 * 1024 * 1024;

    private const FILE_NAME_LENGTH = 80;

    /** A file name from the title, without characters file systems refuse. */
    public function fileName(Note $note): string
    {
        return self::segment($note->displayTitle(), __('Notiz'));
    }

    /**
     * A name that every file system takes as file or folder name: without
     * characters Windows refuses, dots or spaces at the end, or the device
     * names it reserves.
     */
    public static function segment(string $name, string $fallback): string
    {
        $clean = preg_replace('#[\\\\/:*?"<>|\x00-\x1F\x7F]#u', ' ', $name) ?? '';
        $clean = mb_substr(trim(preg_replace('/\s+/u', ' ', $clean) ?? ''), 0, self::FILE_NAME_LENGTH);
        $clean = ltrim(rtrim($clean, '. '), '.');
        if ($clean === '') {
            return $fallback;
        }

        return preg_replace('/^(con|prn|aux|nul|com\d|lpt\d)(?=\.|$)/i', '$1_', $clean) ?? $clean;
    }

    /**
     * Unique file names for several notes, in their order ("Titel", "Titel (2)" …).
     *
     * @param  iterable<Note>  $notes
     * @return array<string, Note> file name (without extension) => note
     */
    public function uniqueFileNames(iterable $notes): array
    {
        $named = [];
        $used = [];
        foreach ($notes as $note) {
            $name = $this->fileName($note);
            $unique = $name;
            for ($i = 2; isset($used[mb_strtolower($unique)]); $i++) {
                $unique = $name.' ('.$i.')';
            }
            $used[mb_strtolower($unique)] = true;
            $named[$unique] = $note;
        }

        return $named;
    }

    /** Markdown with a short header from the metadata. */
    public function markdown(Note $note, FolderTree $tree): string
    {
        $title = trim($note->title) ?: __('Ohne Titel');
        $path = $tree->path($note->folder_id, ' / ');
        $tags = $note->tags();
        $header = array_filter([
            '---',
            'title: '.self::quote($title),
            'author: '.self::quote($note->author),
            'created: '.$note->created_at?->toIso8601String(),
            'updated: '.$note->updated_at?->toIso8601String(),
            $tags !== [] ? 'labels: ['.implode(', ', array_map(self::quote(...), $tags)).']' : null,
            $path !== '' ? 'folder: '.self::quote($path) : null,
            '---',
            '',
        ], fn (?string $line): bool => $line !== null);

        return implode("\n", $header).'# '.$title."\n\n".trim($this->inlineFiles($note->markdown))."\n";
    }

    /** `bild:ID` means nothing outside the app – the data goes into the file. */
    private function inlineFiles(string $markdown): string
    {
        return preg_replace_callback('/(!?)\[([^\]]*)\]\((bild|datei):([\w-]+)\)/', function (array $m): string {
            $file = StoredFile::find($m[4]);
            if ($file === null || ! $file->complete) {
                return $m[0];
            }
            if ($file->size <= self::INLINE_LIMIT && StoredFile::disk()->exists($file->path())) {
                $data = 'data:'.$file->mime.';base64,'.base64_encode((string) StoredFile::disk()->get($file->path()));

                return $m[1].'['.$m[2].']('.$data.')';
            }

            return $m[1].'['.$m[2].']('.$file->url().')';
        }, $markdown) ?? $markdown;
    }

    private static function quote(string $value): string
    {
        return '"'.str_replace('"', '\\"', $value).'"';
    }
}
