<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Support\Format;

/** What an import brought in. `skipped` counts entries that were newer here already. */
final class ImportSummary
{
    public int $notes = 0;

    public int $folders = 0;

    public int $files = 0;

    public int $versions = 0;

    public int $annotations = 0;

    public int $skipped = 0;

    /** @return array{notes:int, folders:int, files:int, versions:int, annotations:int, skipped:int} */
    public function toArray(): array
    {
        return [
            'notes' => $this->notes,
            'folders' => $this->folders,
            'files' => $this->files,
            'versions' => $this->versions,
            'annotations' => $this->annotations,
            'skipped' => $this->skipped,
        ];
    }

    public function sentence(): string
    {
        // Counted nouns as choices of their own: a bare "Notizen" may be a heading elsewhere ("Notes"),
        // and "Ordner" is both forms in German.
        $sentence = __('Eingelesen: :notes, :folders, :files, :versions.', [
            'notes' => trans_choice(':count Notiz|:count Notizen', $this->notes, ['count' => Format::number($this->notes)]),
            'folders' => trans_choice(':count Ordner|:count Ordner', $this->folders, ['count' => Format::number($this->folders)]),
            'files' => trans_choice(':count Datei|:count Dateien', $this->files, ['count' => Format::number($this->files)]),
            'versions' => trans_choice(':count Version|:count Versionen', $this->versions, ['count' => Format::number($this->versions)]),
        ]);

        return $this->skipped > 0
            ? $sentence.' '.__(':count waren hier schon neuer und blieben unverändert.', ['count' => $this->skipped])
            : $sentence;
    }
}
