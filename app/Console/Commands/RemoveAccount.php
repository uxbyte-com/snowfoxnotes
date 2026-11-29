<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsAccount;
use App\Exceptions\AccountRuleViolation;
use App\Services\Accounts;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

use function Laravel\Prompts\confirm;

final class RemoveAccount extends Command implements PromptsForMissingInput
{
    use FindsAccount;

    protected $signature = 'notes:account:remove {name} {--force : ohne Rückfrage}';

    public function getDescription(): string
    {
        return __('Ein Konto entfernen');
    }

    public function handle(Accounts $accounts): int
    {
        $user = $this->findAccount((string) $this->argument('name'));
        if ($user === null) {
            return self::FAILURE;
        }
        if (! $this->option('force')) {
            if (! $this->hasTerminal()) {
                $this->error(__('Ohne Terminal entfernt nur --force ein Konto.'));

                return self::FAILURE;
            }
            if (! confirm(__('Konto „:name“ entfernen? Seine Notizen bleiben.', ['name' => $user->name]), default: false)) {
                $this->info(__('Nichts geändert.'));

                return self::SUCCESS;
            }
        }
        try {
            $accounts->remove($user);
        } catch (AccountRuleViolation $violation) {
            $this->error($violation->getMessage());

            return self::FAILURE;
        }
        $this->info(__('Konto entfernt. Seine Notizen bleiben.'));

        return self::SUCCESS;
    }
}
