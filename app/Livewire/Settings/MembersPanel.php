<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Livewire\Forms\EditAccountForm;
use App\Livewire\Forms\NewAccountForm;
use App\Models\User;
use App\Services\Accounts;
use App\Services\TwoFactor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Settings → Mitglieder: accounts and roles. Admins only. The invite code
 * has a section of its own (InvitePanel).
 *
 * The accounts are a compact list – searching and filtering by role happen in
 * the browser; one account at a time opens for editing, and the form for a
 * new one only appears on demand.
 */
#[RequiresRole(Role::Admin)]
final class MembersPanel extends Component
{
    use ReportsOutcome;

    public NewAccountForm $newAccount;

    public EditAccountForm $edit;

    public bool $creating = false;

    public function toggleCreate(): void
    {
        $this->creating = ! $this->creating;
        $this->cancelEdit();
    }

    public function createAccount(Accounts $accounts): void
    {
        try {
            $user = $accounts->create($this->newAccount->name, $this->newAccount->password, $this->newAccount->role(), $this->newAccount->mayUseAi);
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        $this->newAccount->reset();
        $this->creating = false;
        $this->succeed(__('Konto „:name“ angelegt (:role). Name und Passwort gibst du der Person selbst weiter.', ['name' => $user->name, 'role' => $user->role->label()]));
    }

    /** Opens an account in the list – or closes it again when it is the open one. */
    public function editAccount(int $id): void
    {
        $user = User::find($id);
        if ($user === null || $this->edit->isEditing($user)) {
            $this->cancelEdit();

            return;
        }
        $this->creating = false;
        $this->edit->start($user);
    }

    public function cancelEdit(): void
    {
        $this->edit->reset();
    }

    /** Takes over the name and – when entered – a new password. */
    public function saveAccount(Accounts $accounts): void
    {
        $user = $this->edit->user();
        if ($user === null) {
            $this->cancelEdit();

            return;
        }
        $newPassword = $this->edit->password;
        try {
            $accounts->rename($user, $this->edit->name);
            if ($newPassword !== '') {
                $accounts->setPassword($user, $newPassword);
                // Changing one's own password would otherwise end this session too.
                if ($user->id === Auth::id()) {
                    Auth::login($user, remember: true);
                    session()->regenerate();
                }
            }
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());

            return;
        }
        $this->succeed($newPassword !== ''
            ? __('Konto „:name“ gespeichert. Mit dem neuen Passwort muss es sich überall neu anmelden.', ['name' => $user->name])
            : __('Konto „:name“ gespeichert.', ['name' => $user->name]));
        // Stays open with the saved name; the password field empties.
        $this->edit->start($user->fresh() ?? $user);
    }

    public function setRole(Accounts $accounts, int $id, string $role): void
    {
        $user = User::find($id);
        $chosen = Role::tryFrom($role);
        if ($user === null || $chosen === null) {
            return;
        }
        try {
            $accounts->setRole($user, $chosen);
            $this->succeed(__('„:name“ ist jetzt :role.', ['name' => $user->name, 'role' => $user->role->label()]));
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());
        }
        // Whoever takes away their own admin rights lands on their account.
        if ($user->id === Auth::id() && ! $user->isAdmin()) {
            $this->redirectRoute('settings');
        }
    }

    /** May the account use the AI? Admins always may. */
    public function setAi(Accounts $accounts, int $id, bool $allowed): void
    {
        $user = User::find($id);
        if ($user !== null) {
            $accounts->setAi($user, $allowed);
        }
    }

    /** The phone is gone and so are the recovery codes – the password alone lets the person in again. */
    public function resetTwoFactor(TwoFactor $twoFactor, int $id): void
    {
        $user = User::find($id);
        if ($user === null || ! $user->hasTwoFactor()) {
            return;
        }
        $twoFactor->disable($user);
        $this->succeed(__('Zwei-Faktor-Anmeldung für „:name“ ausgeschaltet. Die Person meldet sich mit dem Passwort an und richtet sie neu ein.', ['name' => $user->name]));
    }

    public function removeAccount(Accounts $accounts, int $id): void
    {
        $user = User::find($id);
        if ($user === null || $user->id === Auth::id()) {
            return;
        }
        try {
            $accounts->remove($user);
            $this->cancelEdit();
            $this->succeed(__('Das Konto „:name“ wurde entfernt. Seine Notizen bleiben.', ['name' => $user->name]));
        } catch (AccountRuleViolation $violation) {
            $this->fail($violation->getMessage());
        }
    }

    public function render(): View
    {
        $people = User::orderBy('name')->get(['id', 'name', 'role', 'can_use_ai', 'created_at', 'two_factor_confirmed_at']);

        return view('livewire.settings.members', [
            'user' => Auth::user(),
            'people' => $people,
            'roleCounts' => collect(Role::cases())->mapWithKeys(fn (Role $role): array => [$role->value => $people->where('role', $role)->count()])->all(),
        ]);
    }
}
