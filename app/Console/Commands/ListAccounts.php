<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Settings\InstanceSettings;
use App\Support\Format;
use Illuminate\Console\Command;

/** Accounts and maintenance from the command line; on webspace without SSH all of it works in the settings too. */
final class ListAccounts extends Command
{
    protected $signature = 'notes:accounts';

    public function getDescription(): string
    {
        return __('Konten, Rollen und Zugangscode anzeigen');
    }

    public function handle(InstanceSettings $settings): int
    {
        $this->table(
            [__('Name'), __('Rolle'), __('Angelegt')],
            User::query()->orderBy('name')->get()->map(fn (User $user): array => [
                $user->name,
                $user->role->label(),
                $user->created_at !== null ? Format::local($user->created_at)->isoFormat(__('DD.MM.YYYY').' '.__('HH:mm')) : null,
            ]),
        );
        $this->line(__('Zugangscode für neue Konten: :code', ['code' => '<info>'.$settings->inviteCode().'</info>']));

        return self::SUCCESS;
    }
}
