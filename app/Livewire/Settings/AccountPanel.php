<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Language;
use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Exceptions\MailNotSent;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Livewire\Forms\PasswordChangeForm;
use App\Models\User;
use App\Services\Accounts;
use App\Services\EmailAddresses;
use App\Services\Mail\InstanceMailer;
use App\Services\TwoFactor;
use App\Support\AccountPreferences;
use App\Support\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Settings → Konto: one's own name, e-mail address, password and two-factor sign-in, signing out
 * and deleting the account (a plain form, App\Http\Controllers\Auth\AccountDeletionController).
 * Everyone may use it.
 */
#[RequiresRole(Role::Reader)]
final class AccountPanel extends Component
{
    use ReportsOutcome;

    /** Confirmation links per account and ten minutes – each one is a mail. */
    private const MAX_CONFIRMATIONS = 3;

    public string $name = '';

    public string $email = '';

    public PasswordChangeForm $password;

    public bool $settingUpTwoFactor = false;

    /** The first code from the app – it proves the secret arrived there. */
    public string $twoFactorCode = '';

    /** Switching off and new recovery codes ask for the password. */
    public string $twoFactorPassword = '';

    /**
     * Recovery codes just made. Not a public property: they live only for the
     * answer that shows them and never travel along in the component's state.
     *
     * @var list<string>|null
     */
    private ?array $recoveryCodes = null;

    public function mount(): void
    {
        $this->name = $this->user()->name;
        $this->email = $this->user()->email ?? '';
        // Coming back from the confirmation link or a refused deletion.
        if (is_string($status = session('accountStatus'))) {
            $this->succeed($status);
        }
        if (is_string($problem = session('accountProblem'))) {
            $this->fail($problem);
        }
    }

    /** The name is the sign-in name and is written as author into new notes. */
    public function saveName(Accounts $accounts): void
    {
        $user = $this->user();
        if (trim($this->name) === $user->name) {
            return;
        }
        try {
            $accounts->rename($user, $this->name);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());
            $this->name = $user->name;

            return;
        }
        $this->succeed(__('Name geändert. Neue Notizen tragen ab jetzt „:name“.', ['name' => $user->name]));
    }

    /** A new address waits for its confirmation; an empty field removes it. */
    public function saveEmail(EmailAddresses $addresses): void
    {
        $user = $this->user();
        if (EmailAddresses::normalize($this->email) === ($user->email ?? '')) {
            return;
        }
        if (trim($this->email) !== '' && ! $this->mayConfirm()) {
            return;
        }
        try {
            $sent = $addresses->change($user, $this->email);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());
            $this->email = $user->email ?? '';

            return;
        } catch (MailNotSent $error) {
            report($error);
            $this->email = $user->email ?? '';
            $this->fail(__('Adresse gespeichert, aber die Bestätigung ließ sich nicht verschicken. Versuch es später noch einmal.'));

            return;
        }
        $this->email = $user->email ?? '';
        $this->succeed(match (true) {
            $user->email === null => __('Adresse entfernt.'),
            $sent => __('Adresse gespeichert. Bitte bestätige sie über den Link, den wir dir gerade geschickt haben.'),
            default => __('Adresse gespeichert. Bestätigen lässt sie sich, sobald ein Admin den E-Mail-Versand einrichtet.'),
        });
    }

    public function resendConfirmation(EmailAddresses $addresses): void
    {
        if (! $this->mayConfirm()) {
            return;
        }
        try {
            $sent = $addresses->sendConfirmation($this->user());
        } catch (MailNotSent $error) {
            report($error);
            $this->fail(__('Die Bestätigung ließ sich nicht verschicken. Versuch es später noch einmal.'));

            return;
        }
        $sent
            ? $this->succeed(__('Neuer Link ist unterwegs.'))
            : $this->fail(__('Gerade lässt sich kein Link verschicken.'));
    }

    public function changePassword(Accounts $accounts): void
    {
        $this->clearOutcome();
        $this->validate(['password.current' => ['required', 'current_password']], ['password.current' => __('Das bisherige Passwort stimmt nicht.')]);
        $user = $this->user();
        try {
            $accounts->setPassword($user, $this->password->new);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        // This session stays – all other sessions of the account end.
        Auth::login($user, remember: true);
        session()->regenerate();
        $this->password->reset();
        $this->succeed(__('Passwort geändert. Andere Geräte müssen sich neu anmelden.'));
    }

    /** Shows the QR code – with a fresh secret each time. */
    public function startTwoFactor(TwoFactor $twoFactor): void
    {
        try {
            $twoFactor->begin($this->user());
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        $this->clearOutcome();
        $this->settingUpTwoFactor = true;
        $this->twoFactorCode = '';
    }

    public function confirmTwoFactor(TwoFactor $twoFactor): void
    {
        $user = $this->user();
        try {
            $this->recoveryCodes = $twoFactor->confirm($user, $this->twoFactorCode);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        // Whoever might have been signed in elsewhere has to pass the second step from now on.
        $user->setRememberToken(Str::random(60));
        $user->save();
        $user->terminateSessions();
        Auth::login($user, remember: true);
        session()->regenerate();
        $this->settingUpTwoFactor = false;
        $this->twoFactorCode = '';
        $this->succeed(__('Zwei-Faktor-Anmeldung ist an. Andere Geräte müssen sich neu anmelden.'));
    }

    /** Leaves the setup – the secret that was never confirmed goes. */
    public function cancelTwoFactor(TwoFactor $twoFactor): void
    {
        if (! $this->user()->hasTwoFactor()) {
            $twoFactor->disable($this->user());
        }
        $this->settingUpTwoFactor = false;
        $this->twoFactorCode = '';
    }

    public function renewRecoveryCodes(TwoFactor $twoFactor): void
    {
        if (! $this->user()->hasTwoFactor() || ! $this->passwordConfirmed()) {
            return;
        }
        $this->recoveryCodes = $twoFactor->renewRecoveryCodes($this->user());
        $this->succeed(__('Neue Wiederherstellungscodes – die alten gelten nicht mehr.'));
    }

    public function disableTwoFactor(TwoFactor $twoFactor): void
    {
        if (! $this->passwordConfirmed()) {
            return;
        }
        $twoFactor->disable($this->user());
        $this->succeed(__('Zwei-Faktor-Anmeldung ist aus. Angemeldet wird wieder nur mit dem Passwort.'));
    }

    /** Hides the recovery codes – any round trip does, since they are not kept. */
    public function dismissRecoveryCodes(): void {}

    /** The language of this account – the page comes back in it. */
    public function setLanguage(string $code): void
    {
        $language = Language::tryFrom($code);
        if ($language === null) {
            return;
        }
        $user = $this->user();
        $user->forceFill(['preferences' => AccountPreferences::sanitize(['language' => $language->value] + ($user->preferences ?? []))])->save();
        $this->redirect(route('settings', ['bereich' => 'account']));
    }

    public function render(InstanceMailer $mailer, TwoFactor $twoFactor): View
    {
        $user = $this->user();
        $secret = $this->settingUpTwoFactor && ! $user->hasTwoFactor() ? $user->two_factor_secret : null;

        return view('livewire.settings.account', [
            'user' => $user,
            'secure' => request()->isSecure(),
            'canMail' => $mailer->available(),
            'twoFactorQr' => $secret !== null ? $twoFactor->qrCode($user, $secret) : null,
            'twoFactorKey' => $secret !== null ? TwoFactor::readable($secret) : null,
            'recoveryCodes' => $this->recoveryCodes,
            'recoveryCodesLeft' => $twoFactor->recoveryCodesLeft($user),
            'language' => Locale::current(),
        ]);
    }

    private function passwordConfirmed(): bool
    {
        $ok = Hash::check($this->twoFactorPassword, $this->user()->getAuthPassword());
        $this->twoFactorPassword = '';
        if (! $ok) {
            $this->fail(__('Das Passwort stimmt nicht.'));
        }

        return $ok;
    }

    private function mayConfirm(): bool
    {
        $key = 'email-confirm:'.$this->user()->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_CONFIRMATIONS)) {
            $this->fail(__('Schon mehrere Links verschickt. Bitte in :minutes Minuten noch einmal.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

            return false;
        }
        RateLimiter::hit($key, 600);

        return true;
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
