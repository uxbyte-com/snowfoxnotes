<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Exceptions\AccountRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Accounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Settings → Konto → Konto löschen. A plain form like signing out: the
 * browser clears this account's offline data first (components/logout-form.ts).
 *
 * The notes stay – they belong to the instance, not to whoever wrote them.
 * The rules are those of Accounts::remove: the last admin cannot go.
 */
final class AccountDeletionController extends Controller
{
    public function __invoke(Request $request, Accounts $accounts): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! Auth::getProvider()->validateCredentials($user, ['password' => (string) $request->input('password')])) {
            return self::back(__('Das Passwort stimmt nicht. Dein Konto besteht weiter.'));
        }
        try {
            $accounts->remove($user);
        } catch (AccountRuleViolation $violation) {
            return self::back($violation->getMessage());
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('Dein Konto ist gelöscht.'));
    }

    private static function back(string $problem): RedirectResponse
    {
        return redirect()->route('settings', ['bereich' => 'account'])->with('accountProblem', $problem);
    }
}
