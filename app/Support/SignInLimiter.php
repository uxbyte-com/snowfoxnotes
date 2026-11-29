<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A small brake against trying passwords on the sign-in page.
 *
 * Per IP for a minute, and per account for five minutes: the IP alone can be
 * faked behind a trusting proxy setup, the account an attacker wants cannot.
 * The account counts once whether it is tried by name or by address; what
 * matches no account counts by what was typed. Creating an account counts by
 * IP only.
 */
final readonly class SignInLimiter
{
    private const MAX_ATTEMPTS = 10;

    private const DELAY_MICROSECONDS = 300_000;

    private const NAME_DECAY_SECONDS = 300;

    /** @param  array<string, int>  $limits  key => decay in seconds */
    private function __construct(private array $limits) {}

    /** @param  string|null  $login  the name or address tried – null when creating an account */
    public static function for(?string $ip, ?string $login): self
    {
        $limits = ['sign-in:'.$ip => 60];
        if ($login !== null) {
            $user = User::findByLogin($login);
            $limits[$user !== null ? 'sign-in:account:'.$user->id : 'sign-in:name:'.mb_strtolower(trim($login))] = self::NAME_DECAY_SECONDS;
        }

        return new self($limits);
    }

    /** Seconds until the next attempt is allowed – null when it is allowed now. */
    public function blockedFor(): ?int
    {
        foreach (array_keys($this->limits) as $key) {
            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                return RateLimiter::availableIn($key);
            }
        }

        return null;
    }

    /** Counts the attempt and slows it down a little. */
    public function hit(): void
    {
        foreach ($this->limits as $key => $decay) {
            RateLimiter::hit($key, $decay);
        }
        usleep(self::DELAY_MICROSECONDS);
    }

    /** It worked – the counters start over. */
    public function clear(): void
    {
        foreach (array_keys($this->limits) as $key) {
            RateLimiter::clear($key);
        }
    }
}
