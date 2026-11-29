<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Settings\InstanceSettings;
use Illuminate\Console\Command;

final class InviteCode extends Command
{
    protected $signature = 'notes:invite-code {--renew : einen neuen Code vergeben}';

    public function getDescription(): string
    {
        return __('Zugangscode anzeigen oder erneuern');
    }

    public function handle(InstanceSettings $settings): int
    {
        $this->line($this->option('renew') ? $settings->renewInviteCode() : $settings->inviteCode());

        return self::SUCCESS;
    }
}
