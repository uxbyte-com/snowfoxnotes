<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\InviteRole;
use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Services\Accounts;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Einladungen: the invite code and what an account becomes that
 * registers itself with it. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class InvitePanel extends Component
{
    use ReportsOutcome;

    /** What an account gets that registers itself with the invite code. */
    public function setInviteRole(Accounts $accounts, string $role): void
    {
        $inviteRole = InviteRole::tryFrom($role);
        if ($inviteRole === null) {
            $this->fail(__('Diese Einstellung gibt es nicht.'));

            return;
        }
        $accounts->setInviteRole($inviteRole);
    }

    public function renewInviteCode(InstanceSettings $settings): void
    {
        $settings->renewInviteCode();
        $this->succeed(__('Neuer Zugangscode vergeben – der alte gilt nicht mehr.'));
    }

    public function render(InstanceSettings $settings): View
    {
        return view('livewire.settings.invites', [
            'invite' => $settings->inviteCode(),
            'inviteRole' => $settings->inviteRole(),
        ]);
    }
}
