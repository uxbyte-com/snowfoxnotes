<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\InviteRole;
use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Exceptions\MailNotSent;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Forms\SignInForm;
use App\Models\User;
use App\Services\Accounts;
use App\Services\EmailAddresses;
use App\Services\Mail\InstanceMailer;
use App\Services\TwoFactor;
use App\Settings\InstanceSettings;
use App\Support\SetupCode;
use App\Support\SignInLimiter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Signing in, creating another account – or setting up the instance on the
 * very first visit. Every new account needs the invite code, the first one
 * too: otherwise anyone could grab a freshly uploaded instance.
 *
 * With two-factor sign-in, the right password only leads to a second step:
 * the account waits in the session until the code from the app follows.
 *
 * Meant for guests, whom the access control lets through as they have no role.
 * Open to every role as well: a reader may still have a sign-in tab open.
 */
#[Layout('layouts.app')]
#[RequiresRole(Role::Reader)]
final class SignIn extends Component
{
    private const MODE_LOGIN = 'login';

    private const MODE_REGISTER = 'register';

    /** The password was right; now the code from the authenticator app (AppServicesTwoFactor). */
    private const MODE_CODE = 'code';

    /** Who passed the password and still owes the code – in the session, never in the page. */
    private const PENDING = 'two-factor.pending';

    /** How long the code may take after the password. */
    private const PENDING_SECONDS = 300;

    /** Wrong codes per account before a pause – six digits must not be guessable. */
    private const MAX_CODE_ATTEMPTS = 5;

    public string $mode = self::MODE_LOGIN;

    public SignInForm $form;

    public ?string $error = null;

    /** The code from the app – or a recovery code. */
    public string $code = '';

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirectIntended(route('home'));
        }
    }

    public function toggleMode(): void
    {
        $this->mode = $this->mode === self::MODE_REGISTER ? self::MODE_LOGIN : self::MODE_REGISTER;
        $this->error = null;
    }

    public function submit(Accounts $accounts, InstanceSettings $settings, EmailAddresses $addresses): void
    {
        $this->error = null;
        $limiter = SignInLimiter::for(request()->ip(), $this->creatingAccount() ? null : $this->form->name);
        $wait = $limiter->blockedFor();
        if ($wait !== null) {
            $this->error = __('Zu viele Versuche. Bitte in :seconds Sekunden noch einmal.', ['seconds' => $wait]);

            return;
        }
        $limiter->hit();

        $user = $this->creatingAccount() ? $this->register($accounts, $settings, $addresses) : $this->authenticate();
        if ($user === null) {
            return;
        }
        $limiter->clear();
        if (! $this->creatingAccount() && $user->hasTwoFactor()) {
            session()->put(self::PENDING, ['user' => $user->id, 'until' => now()->getTimestamp() + self::PENDING_SECONDS]);
            $this->form->password = '';
            $this->mode = self::MODE_CODE;

            return;
        }
        $this->finish($user);
    }

    public function submitCode(TwoFactor $twoFactor): void
    {
        $this->error = null;
        $pending = session(self::PENDING);
        $id = is_array($pending) && ($pending['until'] ?? 0) > now()->getTimestamp() ? ($pending['user'] ?? null) : null;
        $user = is_int($id) ? User::find($id) : null;
        if ($user === null) {
            $this->cancelCode();
            $this->error = __('Das hat zu lange gedauert. Bitte melde dich noch einmal an.');

            return;
        }
        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_CODE_ATTEMPTS)) {
            $this->error = __('Zu viele falsche Codes. Bitte in :seconds Sekunden noch einmal.', ['seconds' => RateLimiter::availableIn($key)]);

            return;
        }
        if (! $twoFactor->verify($user, $this->code)) {
            RateLimiter::hit($key, self::PENDING_SECONDS);
            $this->error = __('Der Code stimmt nicht.');

            return;
        }
        RateLimiter::clear($key);
        session()->forget(self::PENDING);
        $this->finish($user);
    }

    public function cancelCode(): void
    {
        session()->forget(self::PENDING);
        $this->reset('code', 'error');
        $this->mode = self::MODE_LOGIN;
    }

    public function render(InstanceSettings $settings, InstanceMailer $mailer): View
    {
        $needsSetup = $this->needsSetup();
        // The code for the first account is for whoever runs the server – in a file there, not on this page.
        if ($needsSetup) {
            SetupCode::publish($settings->inviteCode());
        }

        return view('livewire.sign-in', [
            'needsSetup' => $needsSetup,
            'setupFile' => SetupCode::FILE,
            'canRegister' => $settings->inviteRole() !== InviteRole::Off,
            'secure' => request()->isSecure(),
            'canReset' => $mailer->available(),
            'status' => session('status'),
        ])->title(__('Anmelden – Snowfox Notes'));
    }

    private function finish(User $user): void
    {
        Auth::login($user, remember: true);
        session()->regenerate();
        // Back to where the sign-in interrupted – an AI app's request for access, for instance.
        $this->redirectIntended(route('home'));
    }

    private function needsSetup(): bool
    {
        return User::query()->doesntExist();
    }

    private function creatingAccount(): bool
    {
        return $this->needsSetup() || $this->mode === self::MODE_REGISTER;
    }

    private function register(Accounts $accounts, InstanceSettings $settings, EmailAddresses $addresses): ?User
    {
        if (! $settings->matchesInviteCode($this->form->code)) {
            $this->error = __('Der Zugangscode stimmt nicht.');

            return null;
        }
        $email = trim($this->form->email);
        try {
            // Checked before the account exists – a wrong address must not leave half an account behind.
            if ($email !== '') {
                $addresses->assertUsable($email);
            }
            $user = $accounts->register($this->form->name, $this->form->password);
        } catch (AccountRuleViolation $violation) {
            $this->error = $violation->getMessage();

            return null;
        }
        if ($email !== '') {
            try {
                $addresses->change($user, $email);
            } catch (MailNotSent $error) {
                // The account works; the link can be sent again from the settings.
                report($error);
            }
        }

        return $user;
    }

    private function authenticate(): ?User
    {
        $user = User::findByLogin($this->form->name);
        if ($user === null || ! Auth::getProvider()->validateCredentials($user, ['password' => $this->form->password])) {
            $this->error = __('Name, E-Mail oder Passwort stimmt nicht.');

            return null;
        }

        return $user;
    }
}
