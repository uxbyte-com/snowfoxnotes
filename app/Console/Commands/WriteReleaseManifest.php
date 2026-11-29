<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Update\ReleaseManifest;
use Illuminate\Console\Command;
use RuntimeException;

/** Writes version and manifest into a release package; called by scripts/build-release.sh. */
final class WriteReleaseManifest extends Command
{
    protected $signature = 'release:manifest {stage : Paketordner} {version : Fassung, etwa 2026-10-05.1200-abc1234}';

    public function getDescription(): string
    {
        return __('Ein Release-Paket für Updates über die Einstellungen vorbereiten');
    }

    public function handle(ReleaseManifest $manifest): int
    {
        try {
            $count = $manifest->write((string) $this->argument('stage'), (string) $this->argument('version'));
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info(__(':count Dateien erfasst, Fassung :version', ['count' => $count, 'version' => (string) $this->argument('version')]));

        return self::SUCCESS;
    }
}
