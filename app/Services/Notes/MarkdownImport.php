<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Support\Milliseconds;

/**
 * Turns Markdown files the browser has read (resources/js/lib/import-markdown.ts)
 * into notes. Folders named in a file's header are created when missing.
 */
final readonly class MarkdownImport
{
    private const MAX_FILES = 500;

    public function __construct(private Notes $notes, private Folders $folders) {}

    /**
     * @param  array<mixed>  $files  each {title, markdown, tags, folderPath, createdAt, date}
     * @param  string|null  $targetFolderId  where the files land; their folder paths start there
     * @return int number of notes created
     */
    public function import(array $files, ?string $targetFolderId = null): int
    {
        $count = 0;
        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            if (! is_array($file)) {
                continue;
            }
            $path = array_values(array_filter(array_map(trim(...), explode('/', (string) ($file['folderPath'] ?? '')))));
            $note = $this->notes->create(
                $this->folders->findOrCreatePath($targetFolderId, $path),
                (string) ($file['title'] ?? ''),
                (string) ($file['markdown'] ?? ''),
                array_map(strval(...), array_values((array) ($file['tags'] ?? []))),
                date: is_string($file['date'] ?? null) ? $file['date'] : null,
            );
            // Keep the date from the file when it carries one.
            if (is_numeric($file['createdAt'] ?? null)) {
                $note->timestamps = false;
                $note->forceFill(['created_at' => Milliseconds::toDate((int) $file['createdAt'])])->save();
            }
            $count++;
        }

        return $count;
    }
}
