<?php

declare(strict_types=1);

namespace App\Services\Offline;

use Illuminate\Support\Arr;

/** One note as a device wrote it offline – see OfflineSync. */
final readonly class OfflineChange
{
    /**
     * @param  int  $base  the revision the device wrote on
     * @param  list<string>|null  $tags  null when the device sent none – the labels stay as they are
     * @param  bool  $created  the device created the note itself
     * @param  int|null  $changedAt  milliseconds, when the device knows
     */
    public function __construct(
        public string $id,
        public int $base,
        public string $title,
        public string $markdown,
        public ?array $tags = null,
        public ?string $folderId = null,
        public bool $created = false,
        public ?int $changedAt = null,
    ) {}

    /** @param  array<mixed>  $change  one entry that passed OfflineSyncRequest's rules */
    public static function fromValidated(array $change): self
    {
        return new self(
            id: Arr::string($change, 'id'),
            base: Arr::integer($change, 'base'),
            title: isset($change['title']) ? Arr::string($change, 'title') : '',
            markdown: isset($change['markdown']) ? Arr::string($change, 'markdown') : '',
            tags: isset($change['tags']) ? array_values(array_filter(Arr::array($change, 'tags'), is_string(...))) : null,
            folderId: isset($change['folderId']) ? Arr::string($change, 'folderId') : null,
            created: Arr::boolean($change, 'created', false),
            changedAt: isset($change['changedAt']) ? Arr::integer($change, 'changedAt') : null,
        );
    }
}
