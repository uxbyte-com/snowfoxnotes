<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountRuleViolation;
use App\Models\User;
use App\Settings\Branding;
use App\Support\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Two-factor sign-in: after the password, a code from an authenticator app
 * (App\Support\Totp) – or one of ten recovery codes, each good once, for
 * when the phone is gone.
 *
 * Setting up goes in two steps: the secret is stored first, two-factor only
 * counts once the first code from the app proves it arrived there. The secret
 * is encrypted with APP_KEY; of the recovery codes only hashes are kept.
 */
final readonly class TwoFactor
{
    public function __construct(private Branding $branding) {}

    private const RECOVERY_CODES = 10;

    /** A new secret to scan – replaces one that was being set up. */
    public function begin(User $user): string
    {
        if ($user->hasTwoFactor()) {
            throw new AccountRuleViolation(__('Die Zwei-Faktor-Anmeldung ist schon eingerichtet.'));
        }
        $secret = Totp::newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /**
     * The first code from the app switches two-factor on.
     *
     * @return list<string> the recovery codes – shown this once
     */
    public function confirm(User $user, string $code): array
    {
        $secret = $user->two_factor_secret;
        $step = $secret !== null && ! $user->hasTwoFactor() ? Totp::match($secret, self::digits($code), time()) : null;
        if ($step === null) {
            throw new AccountRuleViolation(__('Der Code passt nicht. Nimm den aktuellen aus der App – er wechselt alle 30 Sekunden.'));
        }
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => array_map(self::hashOf(...), $codes),
        ])->save();

        return $codes;
    }

    /** Signing in: a code from the app or a recovery code – each only once. */
    public function verify(User $user, string $input): bool
    {
        if (! $user->hasTwoFactor() || $user->two_factor_secret === null) {
            return false;
        }
        $digits = self::digits($input);
        if (preg_match('/^\d{'.Totp::DIGITS.'}$/', $digits) === 1) {
            $step = Totp::match($user->two_factor_secret, $digits, time(), $user->two_factor_last_step);

            // Taken only if no other sign-in used this step or a later one meanwhile – a code counts once.
            return $step !== null && $this->claim($user, ['two_factor_last_step' => $step], fn (Builder $query) => $query
                ->where(fn (Builder $last) => $last->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step)));
        }

        $hash = self::hashOf($input);
        $codes = $user->two_factor_recovery_codes ?? [];
        $left = array_values(array_filter($codes, fn (string $stored): bool => ! hash_equals($stored, $hash)));
        if (count($left) === count($codes)) {
            return false;
        }
        $stored = $user->getRawOriginal('two_factor_recovery_codes');

        // Only against the list as read – two sign-ins with the same code cannot both take it.
        return $this->claim($user, ['two_factor_recovery_codes' => $left], fn (Builder $query) => $query->where('two_factor_recovery_codes', $stored));
    }

    /**
     * Writes the values only where the row still matches – one query, so no
     * second request slips in between reading and writing.
     *
     * @param  array<string, mixed>  $values
     * @param  callable(Builder<User>): mixed  $condition
     */
    private function claim(User $user, array $values, callable $condition): bool
    {
        $query = User::query()->whereKey($user->id);
        $condition($query);
        $user->forceFill($values);
        if ($query->update($user->getDirty()) !== 1) {
            $user->refresh();

            return false;
        }
        $user->syncOriginal();

        return true;
    }

    /** @return list<string> fresh recovery codes – the old ones stop working */
    public function renewRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => array_map(self::hashOf(...), $codes)])->save();

        return $codes;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** Switched off by the person – or by an admin when the phone is lost. */
    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** The secret as a QR code for the app – drawn here, the secret goes to no other service. */
    public function qrCode(User $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        // The app lists the entry under the instance's name.
        return $writer->writeString(Totp::uri($secret, $user->name, $this->branding->name()));
    }

    /** The secret in groups of four – easier to type when the camera fails. */
    public static function readable(string $secret): string
    {
        return implode(' ', str_split($secret, 4));
    }

    /** @return list<string> like `k7q2-m9xd` */
    private function newRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $code = strtolower(Str::random(8));
            $codes[] = substr($code, 0, 4).'-'.substr($code, 4);
        }

        return $codes;
    }

    /** Spaces and hyphens do not matter – copied codes often bring them. */
    private static function digits(string $input): string
    {
        return (string) preg_replace('/[\s-]/', '', $input);
    }

    private static function hashOf(string $code): string
    {
        return hash('sha256', strtolower(self::digits($code)));
    }
}
