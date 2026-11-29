<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Services\Mail\InstanceMailer;
use App\Services\PasswordResets;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * "Passwort vergessen": name or address in, a link by mail out – if the
 * account has a confirmed address. The answer is the same either way, so
 * nobody finds out which accounts exist. Meant for guests, like SignIn.
 */
#[Layout('layouts.app')]
#[RequiresRole(Role::Reader)]
final class ForgotPassword extends Component
{
    /** Requests per IP and minute – each one may send a mail. */
    private const MAX_ATTEMPTS = 5;

    public string $login = '';

    public bool $sent = false;

    public ?string $error = null;

    public function submit(PasswordResets $resets): void
    {
        $this->error = null;
        $key = 'password-reset:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->error = __('Zu viele Versuche. Bitte in :seconds Sekunden noch einmal.', ['seconds' => RateLimiter::availableIn($key)]);

            return;
        }
        RateLimiter::hit($key, 60);
        if (trim($this->login) !== '') {
            $resets->request($this->login);
        }
        $this->sent = true;
    }

    public function render(InstanceMailer $mailer): View
    {
        return view('livewire.forgot-password', [
            'available' => $mailer->available(),
            'minutes' => PasswordResets::VALID_MINUTES,
        ])->title(__('Passwort vergessen – Snowfox Notes'));
    }
}
