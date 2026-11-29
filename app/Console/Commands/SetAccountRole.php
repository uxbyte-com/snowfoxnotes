<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsAccount;
use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Services\Accounts;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

use function Laravel\Prompts\select;

/** The way back when someone locked themselves out. */
final class SetAccountRole extends Command implements PromptsForMissingInput
{
    use FindsAccount;

    protected $signature = 'notes:account:role {name} {role : admin, user oder reader}';

    public function getDescription(): string
    {
        return __('Die Rolle eines Kontos setzen');
    }

    /** @return array<string, Closure(): string> */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'name' => $this->accountPrompt(),
            'role' => fn (): string => (string) select(__('Welche Rolle?'), Role::labels()),
        ];
    }

    public function handle(Accounts $accounts): int
    {
        $user = $this->findAccount((string) $this->argument('name'));
        if ($user === null) {
            return self::FAILURE;
        }
        $role = Role::tryFrom((string) $this->argument('role'));
        if ($role === null) {
            $this->error(__('Diese Rolle gibt es nicht.'));

            return self::FAILURE;
        }
        try {
            $accounts->setRole($user, $role);
        } catch (AccountRuleViolation $violation) {
            $this->error($violation->getMessage());

            return self::FAILURE;
        }
        $this->info(__('„:name“ ist jetzt :role.', ['name' => $user->name, 'role' => $user->role->label()]));

        return self::SUCCESS;
    }
}
