<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Enums\UpdateStage;

/** Where the update stages live, and the small helpers for working with them. */
final class UpdateDirectories
{
    private const BASE = 'app/update';

    private const RESULT_FILE = 'result.json';

    private const LEGACY_RESULT_FILE = 'ergebnis.json';

    public function base(): string
    {
        return storage_path(self::BASE);
    }

    /** The stage's directory – under its old German name if only that exists. */
    public function path(UpdateStage $stage): string
    {
        $current = $this->base().'/'.$stage->value;
        $legacy = $this->base().'/'.$stage->legacyName();

        return ! is_dir($current) && is_dir($legacy) ? $legacy : $current;
    }

    public function info(UpdateStage $stage): ?ReleaseInfo
    {
        $directory = $this->path($stage);
        $file = $directory.'.json';
        if (! is_dir($directory) || ! is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? ReleaseInfo::fromArray($data) : null;
    }

    public function writeInfo(UpdateStage $stage, ReleaseInfo $info): void
    {
        file_put_contents($this->path($stage).'.json', json_encode($info->toArray()));
    }

    /**
     * Where a swap writes its outcome: the current name and the one releases
     * before the English rename read – a rollback may bring one of those back.
     *
     * @return list<string>
     */
    public function resultFiles(): array
    {
        return [$this->base().'/'.self::RESULT_FILE, $this->base().'/'.self::LEGACY_RESULT_FILE];
    }

    public function hasResult(): bool
    {
        return array_filter($this->resultFiles(), is_file(...)) !== [];
    }

    /** The result of the last swap – once, then the files are gone. */
    public function takeResult(): ?UpdateResult
    {
        $result = null;
        foreach ($this->resultFiles() as $file) {
            if ($result === null && is_file($file)) {
                $data = json_decode((string) file_get_contents($file), true);
                $result = is_array($data) ? UpdateResult::fromArray($data) : null;
            }
            @unlink($file);
        }

        return $result;
    }

    public function remove(UpdateStage $stage): void
    {
        $directory = $this->path($stage);
        ReleaseSwap::removeTree($directory);
        @unlink($directory.'.json');
    }
}
