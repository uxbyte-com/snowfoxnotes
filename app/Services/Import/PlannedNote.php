<?php

declare(strict_types=1);

namespace App\Services\Import;

/**
 * A note found in an export, before it is read. Its id is fixed already, so
 * links from other notes can point to it before it exists.
 */
final readonly class PlannedNote
{
    /**
     * @param  string  $path  where the reader finds it again – a path in the archive, a file in the working directory
     * @param  list<string>  $folder  folder names below the import's folder
     */
    public function __construct(
        public string $id,
        public string $path,
        public string $title,
        public array $folder = [],
    ) {}

    /** @return array{id:string, path:string, title:string, folder:list<string>} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'path' => $this->path, 'title' => $this->title, 'folder' => $this->folder];
    }

    /** @param  array<mixed>  $row */
    public static function fromArray(array $row): self
    {
        return new self(
            (string) ($row['id'] ?? ''),
            (string) ($row['path'] ?? ''),
            (string) ($row['title'] ?? ''),
            array_values(array_map(strval(...), (array) ($row['folder'] ?? []))),
        );
    }
}
