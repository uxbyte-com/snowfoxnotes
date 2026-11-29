<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksForPassword;
use App\Console\Commands\Concerns\FindsAccount;
use App\Exceptions\AccountRuleViolation;
use App\Services\Accounts;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

final class SetAccountPassword extends Command implements PromptsForMissingInput
{
    use AsksForPassword;
    use FindsAccount;

    protected $signature = 'notes:account:password {name}';

    public function getDescription(): string
    {
        return __('Passwort eines Kontos setzen');
    }

    public function handle(Accounts $accounts): int
    {
        $user = $this->findAccount((string) $this->argument('name'));
        if ($user === null) {
            return self::FAILURE;
        }
        $password = $this->askForPassword(__('Neues Passwort'));
        if ($password === null) {
            return self::FAILURE;
        }
        try {
            $accounts->setPassword($user, $password);
        } catch (AccountRuleViolation $violation) {
            $this->error($violation->getMessage());

            return self::FAILURE;
        }
        $this->info(__('Passwort gesetzt. Alle Sitzungen dieses Kontos wurden beendet.'));

        return self::SUCCESS;
    }
}
