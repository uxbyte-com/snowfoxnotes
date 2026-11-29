<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountRuleViolation;
use App\Exceptions\MailNotSent;
use App\Mail\EmailConfirmation;
use App\Models\User;
use App\Services\Mail\InstanceMailer;
use App\Support\InstanceUrl;
use App\Support\Locale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * The voluntary e-mail address of an account. A new address waits for its
 * confirmation link; only a confirmed one receives links for a new password –
 * a typo must not hand the account to a stranger.
 *
 * An unconfirmed address holds nothing: whoever enters it next takes it over,
 * so nobody can keep a colleague's address by typing it first.
 */
final readonly class EmailAddresses
{
    public const MAX_LENGTH = 254;

    private const CONFIRM_HOURS = 48;

    public function __construct(private InstanceMailer $mailer) {}

    /**
     * Sets, changes or – with an empty value – removes the address.
     *
     * @return bool whether a confirmation link went out
     *
     * @throws AccountRuleViolation|MailNotSent
     */
    public function change(User $user, string $email): bool
    {
        $email = self::normalize($email);
        if ($email === ($user->email ?? '')) {
            return false;
        }
        if ($email !== '') {
            $this->assertUsable($email, $user);
        }
        DB::transaction(function () use ($user, $email): void {
            if ($email !== '') {
                User::query()->where('email', $email)->whereKeyNot($user->id)->whereNull('email_verified_at')->update(['email' => null]);
            }
            $user->forceFill(['email' => $email === '' ? null : $email, 'email_verified_at' => null])->save();
            // A link still pending went to the old address.
            DB::table('password_reset_tokens')->where('user_id', $user->id)->delete();
        });

        return $email !== '' && $this->sendConfirmation($user);
    }

    /** @throws AccountRuleViolation */
    public function assertUsable(string $email, ?User $except = null): void
    {
        $email = self::normalize($email);
        if (mb_strlen($email) > self::MAX_LENGTH || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new AccountRuleViolation(__('Das sieht nicht nach einer E-Mail-Adresse aus.'));
        }
        $other = User::findByEmail($email);
        if ($other !== null && $other->id !== $except?->id && $other->email_verified_at !== null) {
            throw new AccountRuleViolation(__('Diese Adresse gehört hier schon zu einem anderen Konto.'));
        }
        // The sign-in takes a name first – an address that is someone's name would never reach this account.
        $named = User::findByName($email);
        if ($named !== null && $named->id !== $except?->id) {
            throw new AccountRuleViolation(__('Diese Adresse ist hier schon der Name eines Kontos.'));
        }
    }

    /**
     * @return bool false when there is nothing to confirm or no way to send mail
     *
     * @throws MailNotSent
     */
    public function sendConfirmation(User $user): bool
    {
        if ($user->email === null || $user->email_verified_at !== null || ! $this->mailer->available()) {
            return false;
        }
        $url = InstanceUrl::during(fn (): string => URL::temporarySignedRoute('email.confirm', now()->addHours(self::CONFIRM_HOURS), [
            'user' => $user->id,
            'hash' => self::hashOf((string) $user->email),
        ]));
        $mail = (new EmailConfirmation($user->name, $url, self::CONFIRM_HOURS))->locale(Locale::for($user, request())->value);
        $this->mailer->send($user->email, $mail);

        return true;
    }

    /** The link from the mail – valid only for the address it was sent to. */
    public function confirm(User $user, string $hash): bool
    {
        if ($user->email === null || ! hash_equals(self::hashOf($user->email), $hash)) {
            return false;
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return true;
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function hashOf(string $email): string
    {
        return hash('sha256', $email);
    }
}
