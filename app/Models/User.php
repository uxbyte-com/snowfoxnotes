<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An account of this instance. All accounts see the same notes; the account
 * is for signing in, records authorship and mentions – and its role decides
 * what it may do.
 *
 * The e-mail address is voluntary and stored in lower case; only a confirmed
 * one receives password reset links (App\Services\EmailAddresses).
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes SHA-256 of each unused code
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property array<string, string|bool|null>|null $preferences see App\Support\AccountPreferences
 * @property Role $role
 * @property bool $can_use_ai
 * @property Carbon|null $reminded_on the day of the last morning reminder (App\Services\Reminders\Reminders)
 * @property Carbon|null $created_at
 */
#[Fillable(['name', 'password', 'role', 'can_use_ai'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'can_use_ai' => 'boolean',
            'email_verified_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'preferences' => 'array',
            'reminded_on' => 'date',
        ];
    }

    /** @return HasMany<AccessToken, $this> MCP keys of this account */
    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class);
    }

    /** @return HasMany<PushSubscription, $this> devices that get push messages */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /** @return HasMany<Mention, $this> */
    public function inbox(): HasMany
    {
        return $this->hasMany(Mention::class, 'to_user_id')->latest('updated_at');
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function canWrite(): bool
    {
        return $this->role->canWrite();
    }

    /** AI costs money – admins always may, everyone else when ticked. */
    public function mayUseAi(): bool
    {
        return $this->isAdmin() || $this->can_use_ai;
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Has the person confirmed the address – may reset links go there? */
    public function hasConfirmedEmail(): bool
    {
        return $this->email !== null && $this->email_verified_at !== null;
    }

    /** Names are unique regardless of case. */
    public static function findByName(string $name): ?self
    {
        return static::query()->whereNameIs($name)->first();
    }

    /** Addresses are stored in lower case – any spelling finds them. */
    public static function findByEmail(string $email): ?self
    {
        $email = mb_strtolower(trim($email));

        return $email === '' ? null : static::query()->where('email', $email)->first();
    }

    /**
     * What the sign-in field holds: the name – or, failing that, the address.
     * The name goes first, so an older name with an `@` keeps working.
     */
    public static function findByLogin(string $login): ?self
    {
        return self::findByName($login) ?? (str_contains($login, '@') ? self::findByEmail($login) : null);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function whereNameIs(Builder $query, string $name): void
    {
        $query->whereRaw('lower(name) = lower(?)', [trim($name)]);
    }

    /** Signs the account out everywhere – after a password change or removal. */
    public function terminateSessions(): void
    {
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }
}
