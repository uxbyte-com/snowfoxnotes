<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use function Laravel\Prompts\password;

/** A password typed in hidden – as an argument it would stay in the shell history and the process list. */
trait AsksForPassword
{
    use UsesTerminal;

    /** Asked twice: nobody sees a typo. Null when there is no terminal or the two differ. */
    private function askForPassword(string $label): ?string
    {
        if (! $this->hasTerminal()) {
            $this->error(__('Das Passwort lässt sich nur in einem Terminal eingeben.'));

            return null;
        }
        $password = password($label, required: __('Das Passwort fehlt.'));
        $again = password(__('Noch einmal zur Sicherheit'), required: __('Das Passwort fehlt.'));
        if ($password !== $again) {
            $this->error(__('Die beiden Passwörter sind nicht gleich.'));

            return null;
        }

        return $password;
    }
}
