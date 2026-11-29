<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\ImportSource;

/**
 * Where an import stands – kept as JSON in its working directory between the
 * requests that carry it out (App\Services\Import\Importer).
 */
final class ImportJob
{
    /** Problems kept for the summary – the first ones say enough. */
    private const MAX_PROBLEMS = 20;

    /**
     * @param  list<PlannedNote>  $notes
     * @param  array<string, string>  $files  source (path in the archive, or a hash) => stored file id
     * @param  list<string>  $problems
     */
    public function __construct(
        public readonly string $id,
        public readonly int $ownerId,
        public readonly ImportSource $source,
        public readonly string $packageId,
        public readonly array $notes,
        public readonly int $folderCount,
        public readonly int $attachmentCount,
        public int $cursor = 0,
        public ?string $rootFolderId = null,
        public array $files = [],
        public int $imported = 0,
        public int $filesStored = 0,
        public array $problems = [],
    ) {}

    public function total(): int
    {
        return count($this->notes);
    }

    public function finished(): bool
    {
        return $this->cursor >= $this->total();
    }

    public function started(): bool
    {
        return $this->rootFolderId !== null;
    }

    public function problem(string $text): void
    {
        if (count($this->problems) < self::MAX_PROBLEMS) {
            $this->problems[] = $text;
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ownerId' => $this->ownerId,
            'source' => $this->source->value,
            'packageId' => $this->packageId,
            'notes' => array_map(fn (PlannedNote $note): array => $note->toArray(), $this->notes),
            'folderCount' => $this->folderCount,
            'attachmentCount' => $this->attachmentCount,
            'cursor' => $this->cursor,
            'rootFolderId' => $this->rootFolderId,
            'files' => $this->files,
            'imported' => $this->imported,
            'filesStored' => $this->filesStored,
            'problems' => $this->problems,
        ];
    }

    /** @param  array<mixed>  $data */
    public static function fromArray(array $data): ?self
    {
        $source = ImportSource::tryFrom((string) ($data['source'] ?? ''));
        if ($source === null || ! is_string($data['id'] ?? null) || ! is_array($data['notes'] ?? null)) {
            return null;
        }

        return new self(
            $data['id'],
            (int) ($data['ownerId'] ?? 0),
            $source,
            (string) ($data['packageId'] ?? ''),
            array_values(array_map(fn (mixed $row): PlannedNote => PlannedNote::fromArray((array) $row), $data['notes'])),
            (int) ($data['folderCount'] ?? 0),
            (int) ($data['attachmentCount'] ?? 0),
            (int) ($data['cursor'] ?? 0),
            is_string($data['rootFolderId'] ?? null) ? $data['rootFolderId'] : null,
            array_map(strval(...), (array) ($data['files'] ?? [])),
            (int) ($data['imported'] ?? 0),
            (int) ($data['filesStored'] ?? 0),
            array_values(array_map(strval(...), (array) ($data['problems'] ?? []))),
        );
    }
}
