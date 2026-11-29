<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AsksForPassword;
use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Services\Accounts;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

use function Laravel\Prompts\select;

final class CreateAccount extends Command implements PromptsForMissingInput
{
    use AsksForPassword;

    protected $signature = 'notes:account:create {name} {--role= : admin, user oder reader}';

    public function getDescription(): string
    {
        return __('Ein Konto anlegen');
    }

    /** @return array<string, string> */
    protected function promptForMissingArgumentsUsing(): array
    {
        return ['name' => __('Wie soll das Konto heißen?')];
    }

    public function handle(Accounts $accounts): int
    {
        $choice = $this->option('role') ?? ($this->hasTerminal() ? select(__('Welche Rolle?'), Role::labels(), default: Role::User->value) : Role::User->value);
        $role = Role::tryFrom((string) $choice);
        if ($role === null) {
            $this->error(__('Diese Rolle gibt es nicht.'));

            return self::FAILURE;
        }
        $password = $this->askForPassword(__('Passwort für das Konto'));
        if ($password === null) {
            return self::FAILURE;
        }
        try {
            $user = $accounts->create((string) $this->argument('name'), $password, $role);
        } catch (AccountRuleViolation $violation) {
            $this->error($violation->getMessage());

            return self::FAILURE;
        }
        $this->info(__('Konto „:name“ angelegt (:role).', ['name' => $user->name, 'role' => $user->role->label()]));

        return self::SUCCESS;
    }
}
