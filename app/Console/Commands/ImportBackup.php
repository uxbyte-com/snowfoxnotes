<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Backup\LegacyImport;
use Illuminate\Console\Command;

final class ImportBackup extends Command
{
    protected $signature = 'notes:import {file : JSON- oder ZIP-Sicherung der alten App}';

    public function getDescription(): string
    {
        return __('Sicherung der alten App einlesen (ergänzt den Bestand)');
    }

    public function handle(LegacyImport $import): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error(__('Die Datei gibt es nicht.'));

            return self::FAILURE;
        }
        foreach ($import->fromPath($file)->toArray() as $key => $value) {
            $this->line(str_pad((string) $key, 12).$value);
        }

        return self::SUCCESS;
    }
}
