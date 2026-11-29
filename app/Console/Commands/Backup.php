<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\AutoBackup;
use App\Support\Format;
use Illuminate\Console\Command;

/**
 * The automatic backup in one go – for servers with cron, where nobody has to
 * visit the instance for it to back itself up. Keeps and copies away like the
 * one from the settings.
 */
final class Backup extends Command
{
    protected $signature = 'notes:backup {--if-due : Only when the setting says one is due}';

    public function getDescription(): string
    {
        return __('Die ganze Instanz sichern – wie die automatische Sicherung, in einem Zug');
    }

    public function handle(AutoBackup $backup): int
    {
        if ($this->option('if-due') && ! $backup->running() && ! $backup->due()) {
            $this->line(__('Keine Sicherung fällig.'));

            return self::SUCCESS;
        }
        @set_time_limit(0);
        if (! $backup->work(null)) {
            $this->error($backup->problem()['text'] ?? __('Gerade läuft schon eine Sicherung.'));

            return self::FAILURE;
        }
        $latest = $backup->archives()[0] ?? null;
        $this->info(__('Gesichert: :name (:size)', ['name' => $latest['name'] ?? '', 'size' => Format::bytes($latest['size'] ?? 0)]));
        if ($backup->offsiteProblem() !== null) {
            $this->warn(__('Die Kopie außer Haus fehlt: :problem', ['problem' => $backup->offsiteProblem()['text']]));
        }

        return self::SUCCESS;
    }
}
