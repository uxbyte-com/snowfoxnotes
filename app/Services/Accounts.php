<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InviteRole;
use App\Enums\Role;
use App\Exceptions\AccountRuleViolation;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Notes\Folders;
use App\Services\Notes\WelcomeContent;
use App\Settings\InstanceSettings;
use App\Support\Locale;
use App\Support\SetupCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creating, changing and removing accounts – the same rules for web and
 * console.
 *
 * One rule stands above all: there is always at least one admin. Otherwise
 * nobody could manage accounts, keys or updates any more.
 */
final readonly class Accounts
{
    public const NAME_MIN_LENGTH = 2;

    public const NAME_MAX_LENGTH = 40;

    public const PASSWORD_MIN_LENGTH = 8;

    public function __construct(
        private InstanceSettings $settings,
        private WelcomeContent $welcome,
        private FolderSharing $sharing,
        private Folders $folders,
    ) {}

    /** The very first account is always an admin – otherwise nobody could become one. */
    public function create(string $name, string $password, Role $role = Role::User, bool $mayUseAi = true): User
    {
        $name = $this->validName($name);
        $this->assertPassword($password);
        $first = User::query()->doesntExist();
        $user = User::create([
            'name' => $name,
            'password' => $password,
            'role' => $first ? Role::Admin : $role,
            'can_use_ai' => $first || $mayUseAi,
        ]);
        if ($first) {
            SetupCode::withdraw();
            // The instance keeps the language it was set up in – also for the sign-in page from now on.
            if ($this->settings->language() === null) {
                $this->settings->setLanguage(Locale::current());
            }
            if ($this->welcome->isNeeded()) {
                $this->welcome->seed($name);
            }
        }

        return $user;
    }

    /** Self-registration with the invite code. */
    public function register(string $name, string $password): User
    {
        $isFirst = User::query()->doesntExist();
        $role = $this->settings->inviteRole()->role();
        if ($role === null && ! $isFirst) {
            throw new AccountRuleViolation(__('Neue Konten legt hier nur ein Admin an.'));
        }

        // Self-registered accounts get no AI until an admin allows it – it costs money.
        return $this->create($name, $password, $role ?? Role::Reader, mayUseAi: $isFirst);
    }

    public function inviteRole(): InviteRole
    {
        return $this->settings->inviteRole();
    }

    public function setInviteRole(InviteRole $role): void
    {
        $this->settings->setInviteRole($role);
    }

    public function rename(User $user, string $name): void
    {
        $user->update(['name' => $this->validName($name, $user)]);
    }

    /** Ends every session of the account – the stolen one too. */
    public function setPassword(User $user, string $password): void
    {
        $this->assertPassword($password);
        // A new remember token too – otherwise the "stay signed in" cookie of a stolen device keeps working.
        $user->setRememberToken(Str::random(60));
        $user->update(['password' => $password]);
        $user->terminateSessions();
        // A reset link still pending would undo the change.
        DB::table('password_reset_tokens')->where('user_id', $user->id)->delete();
    }

    public function setRole(User $user, Role $role): void
    {
        if ($user->isAdmin() && $role !== Role::Admin && $this->adminCount() <= 1) {
            throw new AccountRuleViolation(__('Es muss mindestens einen Admin geben.'));
        }
        $user->update(['role' => $role]);
    }

    public function setAi(User $user, bool $allowed): void
    {
        $user->update(['can_use_ai' => $allowed]);
    }

    /**
     * The inbox belongs to the account and goes with it. Mentions this person
     * wrote stay – they then read "Jemand".
     *
     * Restricted folders that others see pass to one of them; those only this
     * account saw go for good – they were private (FolderSharing::handOver).
     */
    public function remove(User $user): void
    {
        if (User::query()->count() <= 1) {
            throw new AccountRuleViolation(__('Das letzte Konto lässt sich nicht entfernen.'));
        }
        if ($user->isAdmin() && $this->adminCount() <= 1) {
            throw new AccountRuleViolation(__('Der letzte Admin lässt sich nicht entfernen.'));
        }
        $this->sharing->handOver($user, $this->folders);
        $user->terminateSessions();
        $user->inbox()->delete();
        $user->accessTokens()->delete();
        $user->delete();
    }

    private function adminCount(): int
    {
        return User::query()->where('role', Role::Admin)->count();
    }

    private function validName(string $name, ?User $except = null): string
    {
        $name = trim($name);
        if (mb_strlen($name) < self::NAME_MIN_LENGTH) {
            throw new AccountRuleViolation(__('Der Name braucht mindestens 2 Zeichen.'));
        }
        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw new AccountRuleViolation(__('Der Name ist zu lang.'));
        }
        // The sign-in tells addresses by their "@" – older names with one keep working, new ones get none.
        if (str_contains($name, '@') && mb_strtolower($name) !== mb_strtolower($except->name ?? '')) {
            throw new AccountRuleViolation(__('Ein Name darf kein @ enthalten – daran erkennt die Anmeldung E-Mail-Adressen.'));
        }
        $other = User::findByName($name);
        if ($other !== null && $other->id !== $except?->id) {
            throw new AccountRuleViolation(__('Diesen Namen gibt es hier schon.'));
        }

        return $name;
    }

    private function assertPassword(string $password): void
    {
        if (strlen($password) < self::PASSWORD_MIN_LENGTH) {
            throw new AccountRuleViolation(__('Das Passwort braucht mindestens 8 Zeichen.'));
        }
    }
}
