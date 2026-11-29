<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Models\User;
use Closure;

use function Laravel\Prompts\suggest;

/** Looks up the account named on the command line – or asks for it – and reports when it does not exist. */
trait FindsAccount
{
    use UsesTerminal;

    /** @return array<string, Closure(): string> */
    protected function promptForMissingArgumentsUsing(): array
    {
        return ['name' => $this->accountPrompt()];
    }

    /** @return Closure(): string */
    private function accountPrompt(): Closure
    {
        return fn (): string => suggest(__('Welches Konto?'), User::query()->orderBy('name')->pluck('name')->all(), required: __('Der Name fehlt.'));
    }

    private function findAccount(string $name): ?User
    {
        $user = User::findByName($name);
        if ($user === null) {
            $this->error(__('Dieses Konto gibt es nicht.'));
        }

        return $user;
    }
}
