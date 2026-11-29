<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notes\Housekeeping;
use App\Services\Search\Search;
use Illuminate\Console\Command;

final class Maintain extends Command
{
    protected $signature = 'notes:maintain';

    public function getDescription(): string
    {
        return __('Papierkorb nach Frist leeren, verwaiste Dateien entfernen, Suchindex neu aufbauen');
    }

    public function handle(Housekeeping $housekeeping, Search $search): int
    {
        $this->line(__('Papierkorb: :count', ['count' => $housekeeping->purgeOldTrash()]));
        $this->line(__('Dateien ohne Notiz: :count', ['count' => $housekeeping->pruneFiles()]));
        $search->rebuild();
        $this->info(__('Suchindex neu aufgebaut.'));

        return self::SUCCESS;
    }
}
