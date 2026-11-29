<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountRuleViolation;
use App\Exceptions\MailNotSent;
use App\Mail\PasswordResetLink;
use App\Models\User;
use App\Services\Mail\InstanceMailer;
use App\Support\InstanceUrl;
use App\Support\Locale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * "Passwort vergessen": a link by mail, valid for an hour and only once.
 *
 * Whether an account exists stays secret – the page says the same either
 * way, and just as fast: the mail goes out after the answer. Links only go
 * to confirmed addresses (App\Services\EmailAddresses). Only the SHA-256 of
 * a link is stored.
 */
final readonly class PasswordResets
{
    public const VALID_MINUTES = 60;

    /** A new link per account at most this often – a flood would land in someone's inbox. */
    private const RESEND_SECONDS = 60;

    public function __construct(private InstanceMailer $mailer, private Accounts $accounts) {}

    /** Name or address as typed on the sign-in page. */
    public function request(string $login): void
    {
        $user = User::findByLogin(trim($login));
        if ($user === null || ! $user->hasConfirmedEmail() || ! $this->mailer->available()) {
            return;
        }
        $last = DB::table('password_reset_tokens')->where('user_id', $user->id)->value('created_at');
        if (is_string($last) && Carbon::parse($last)->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            return;
        }
        $token = Str::random(64);
        DB::table('password_reset_tokens')->upsert(
            ['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'created_at' => now()],
            ['user_id'],
            ['token_hash', 'created_at'],
        );
        // In the language of the account – whoever asks is not signed in.
        $mail = (new PasswordResetLink($user->name, InstanceUrl::during(fn (): string => route('password.reset', $token)), self::VALID_MINUTES))
            ->locale(Locale::for($user, request())->value);
        defer(function () use ($user, $mail): void {
            try {
                $this->mailer->send((string) $user->email, $mail);
            } catch (MailNotSent $error) {
                // The person learns nothing here either; the admin finds it in the log.
                report($error);
            }
        });
    }

    /** The account a link belongs to – null when it is unknown, used or expired. */
    public function accountFor(string $token): ?User
    {
        return User::query()->whereIn('id', DB::table('password_reset_tokens')
            ->select('user_id')
            ->where('token_hash', hash('sha256', $token))
            ->where('created_at', '>', now()->subMinutes(self::VALID_MINUTES)))
            ->first();
    }

    /**
     * Sets the new password. Every session ends with it – a thief who had
     * access is out too (Accounts::setPassword).
     *
     * @throws AccountRuleViolation
     */
    public function reset(string $token, string $password): User
    {
        $user = $this->accountFor($token);
        if ($user === null) {
            throw new AccountRuleViolation(__('Dieser Link gilt nicht mehr. Fordere bitte einen neuen an.'));
        }
        $this->accounts->setPassword($user, $password);

        return $user;
    }
}
