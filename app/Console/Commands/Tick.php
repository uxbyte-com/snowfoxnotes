<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Clock;
use Illuminate\Console\Command;

/**
 * For a server with cron – every five minutes: sends the morning reminders
 * that are due and makes a due automatic backup in one go (App\Services\Clock).
 */
final class Tick extends Command
{
    protected $signature = 'notes:tick';

    public function getDescription(): string
    {
        return __('Fällige Erinnerungen verschicken und eine fällige Sicherung machen – für Cron, alle fünf Minuten');
    }

    public function handle(Clock $clock): int
    {
        @set_time_limit(0);
        $clock->tick(null);

        return self::SUCCESS;
    }
}
