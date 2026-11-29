<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Livewire\Authorization\RequiresRole;
use App\Services\PasswordResets;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The page behind the link from the mail: a new password, then signing in
 * with it. Every session of the account ends on the way (Accounts::setPassword).
 */
#[Layout('layouts.app')]
#[RequiresRole(Role::Reader)]
final class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $password = '';

    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function submit(PasswordResets $resets): void
    {
        $this->error = null;
        try {
            $resets->reset($this->token, $this->password);
        } catch (AccountRuleViolation $violation) {
            $this->error = $violation->getMessage();

            return;
        }
        session()->flash('status', __('Dein neues Passwort gilt. Melde dich damit an.'));
        $this->redirectRoute('login');
    }

    public function render(PasswordResets $resets): View
    {
        $account = $resets->accountFor($this->token);

        return view('livewire.reset-password', ['name' => $account?->name, 'valid' => $account !== null])
            ->title(__('Neues Passwort – Snowfox Notes'));
    }
}
