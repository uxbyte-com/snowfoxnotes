<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailAddresses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * The link from the confirmation mail. Works signed out as well – it is often
 * opened on the phone. The signature guards the address, the hash ties the
 * link to the address it was sent to.
 */
final class EmailConfirmationController extends Controller
{
    public function __invoke(EmailAddresses $addresses, int $user, string $hash): RedirectResponse
    {
        $account = User::find($user);
        $confirmed = $account !== null && $addresses->confirm($account, $hash);
        $status = $confirmed
            ? __('Deine E-Mail-Adresse ist bestätigt. Ein vergessenes Passwort lässt sich jetzt selbst zurücksetzen.')
            : __('Dieser Link passt nicht mehr zu deiner Adresse. Fordere in den Einstellungen unter Konto einen neuen an.');

        return Auth::check()
            ? redirect()->route('settings', ['bereich' => 'account'])->with('accountStatus', $status)
            : redirect()->route('login')->with('status', $status);
    }
}
