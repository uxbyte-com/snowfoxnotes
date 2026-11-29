<?php

declare(strict_types=1);

namespace App\Services\Import;

/** One note as a reader made it: Markdown in the app's storage format, ready to be saved. */
final readonly class ImportedNote
{
    /**
     * @param  list<string>  $tags
     * @param  int|null  $createdAt  Unix time
     * @param  int|null  $updatedAt  Unix time
     * @param  string|null  $date  the calendar day, `Y-m-d`
     * @param  bool  $aiGenerated  marked as text by an AI (`ai_generated: true` in the header)
     */
    public function __construct(
        public string $title,
        public string $markdown,
        public array $tags = [],
        public ?int $createdAt = null,
        public ?int $updatedAt = null,
        public ?string $date = null,
        public bool $aiGenerated = false,
    ) {}
}
