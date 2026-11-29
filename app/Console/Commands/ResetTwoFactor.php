<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsAccount;
use App\Services\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

/** The way back when the only admin has lost the phone and the recovery codes. */
final class ResetTwoFactor extends Command implements PromptsForMissingInput
{
    use FindsAccount;

    protected $signature = 'notes:account:2fa-off {name}';

    public function getDescription(): string
    {
        return __('Zwei-Faktor-Anmeldung eines Kontos ausschalten');
    }

    public function handle(TwoFactor $twoFactor): int
    {
        $user = $this->findAccount((string) $this->argument('name'));
        if ($user === null) {
            return self::FAILURE;
        }
        if (! $user->hasTwoFactor()) {
            $this->info(__('Für „:name“ ist die Zwei-Faktor-Anmeldung gar nicht an.', ['name' => $user->name]));

            return self::SUCCESS;
        }
        $twoFactor->disable($user);
        $this->info(__('Zwei-Faktor-Anmeldung für „:name“ ausgeschaltet. Angemeldet wird jetzt mit dem Passwort.', ['name' => $user->name]));

        return self::SUCCESS;
    }
}
