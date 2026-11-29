<?php

declare(strict_types=1);

namespace App\Services\Notes;

/** The answer to the editor's autosave (resources/js/editor/autosave.ts). */
final readonly class SaveResult
{
    /** @param  bool  $conflict  the note had moved on elsewhere; the overwritten state went into the history */
    public function __construct(
        public int $revision,
        public bool $conflict = false,
    ) {}

    /** @return array{revision:int, conflict:bool} */
    public function toArray(): array
    {
        return ['revision' => $this->revision, 'conflict' => $this->conflict];
    }
}
