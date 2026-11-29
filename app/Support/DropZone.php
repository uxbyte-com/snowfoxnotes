<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A place something was dropped on (`data-dnd-zone` in the views):
 * `folder:ID`, `root-notes`, `root-folders`, `trash`.
 */
final readonly class DropZone
{
    private const FOLDER_PREFIX = 'folder:';

    private function __construct(public string $zone) {}

    public static function parse(string $zone): self
    {
        return new self($zone);
    }

    /** Dropping onto a folder row. */
    public static function folder(string $id): self
    {
        return new self(self::FOLDER_PREFIX.$id);
    }

    public function folderId(): ?string
    {
        return str_starts_with($this->zone, self::FOLDER_PREFIX) ? substr($this->zone, strlen(self::FOLDER_PREFIX)) : null;
    }

    public function isTrash(): bool
    {
        return $this->zone === 'trash';
    }

    public function isTopLevelNotes(): bool
    {
        return $this->zone === 'root-notes';
    }

    public function isTopLevelFolders(): bool
    {
        return $this->zone === 'root-folders';
    }
}
