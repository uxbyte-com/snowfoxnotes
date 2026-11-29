<?php

declare(strict_types=1);

namespace App\Services\Reminders;

use App\Exceptions\MailNotSent;
use App\Mail\Reminder;
use App\Models\Mention;
use App\Models\User;
use App\Services\Mail\InstanceMailer;
use App\Services\Notes\Calendar;
use App\Services\Push\PushSender;
use App\Support\AccountPreferences;
use App\Support\Day;
use App\Support\Locale;
use App\Support\Text\Markdown;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

use function Illuminate\Support\defer;

/**
 * The morning reminder (Einstellungen → Notizen und Start → Erinnerungen):
 * at the time an account chose, once a day, what is due today – by mail and
 * as a push message to every device it switched them on for. Nothing to say,
 * nothing sent.
 *
 * Something has to look at the clock: a cron service calling the tick address
 * (App\Http\Controllers\TickController), `php artisan notes:tick`, or – as a
 * last resort – the requests of people working here (`maybeSend`).
 */
final readonly class Reminders
{
    /** The clock is looked at no more often than this on ordinary requests. */
    private const CHECK_SECONDS = 300;

    private const CHECKED = 'reminders-checked';

    public function __construct(
        private Calendar $calendar,
        private PushSender $push,
        private InstanceMailer $mailer,
    ) {}

    /** On an ordinary request: every few minutes, after the response, whoever is due is reminded. */
    public function maybeSend(): void
    {
        if (Cache::add(self::CHECKED, true, self::CHECK_SECONDS)) {
            defer(fn () => $this->sendDue());
        }
    }

    /** @return int how many accounts got a reminder */
    public function sendDue(): int
    {
        $now = now();
        $today = $now->format('Y-m-d');
        $sent = 0;
        $waiting = User::query()->whereNotNull('preferences')
            ->where(fn ($query) => $query->whereNull('reminded_on')->orWhere('reminded_on', '<', $today))->get();
        foreach ($waiting as $user) {
            $choice = AccountPreferences::reminder($user->preferences ?? []);
            if ($choice === null || $choice['at'] > $now->format('H:i')) {
                continue;
            }
            // Noted first: whatever fails after this must not lead to a second reminder on the same day.
            $user->forceFill(['reminded_on' => $today])->save();
            $sent += $this->remind($user, $choice) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Reminds the account now – also for "Ausprobieren".
     *
     * @param  array{at:string, mail:bool, tasks:bool, notes:bool, inbox:bool}|null  $choice  null: everything, by mail too
     * @return array{mail:bool, push:int}|null null when there was nothing to say
     */
    public function remind(User $user, ?array $choice = null): ?array
    {
        $choice ??= ['at' => '', 'mail' => true, 'tasks' => true, 'notes' => true, 'inbox' => true];
        $digest = $this->digest($user, $choice);
        if ($digest === null) {
            return null;
        }
        $mailed = false;
        if ($choice['mail'] && $user->hasConfirmedEmail() && $this->mailer->available()) {
            try {
                $this->mailer->send((string) $user->email, (new Reminder($user->name, $digest))->locale(Locale::for($user)->value));
                $mailed = true;
            } catch (MailNotSent $error) {
                // The person learns nothing here; the admin finds it in the log.
                report($error);
            }
        }

        return ['mail' => $mailed, 'push' => $this->push->wake($user)];
    }

    /**
     * What is due today for the account – gathered as that account, so it
     * holds only what it may see. Null when there is nothing.
     *
     * @param  array{at:string, mail:bool, tasks:bool, notes:bool, inbox:bool}  $choice
     */
    public function digest(User $user, array $choice): ?Digest
    {
        $previous = Auth::user();
        Auth::setUser($user);
        try {
            $today = Day::today();
            $digest = new Digest(
                day: $today,
                tasks: $choice['tasks'] ? array_values(array_map(
                    fn (array $task): string => Markdown::plainText($task['text'], 200) ?: __('Ohne Text'),
                    array_filter($this->calendar->tasksOn($today), fn (array $task): bool => ! $task['done']),
                )) : [],
                overdue: $choice['tasks'] ? count($this->calendar->overdue()) : 0,
                notes: $choice['notes'] ? array_values($this->calendar->notesOn($today)->map->displayTitle()->all()) : [],
                mentions: $choice['inbox'] ? $this->unread($user) : [],
            );
        } finally {
            if ($previous !== null) {
                Auth::setUser($previous);
            } else {
                Auth::forgetUser();
            }
        }

        return $digest->isEmpty() ? null : $digest;
    }

    /** @return list<array{from:string, title:string}> */
    private function unread(User $user): array
    {
        return array_values(Mention::with('from')->whereHas('note')->where('to_user_id', $user->id)->whereNull('seen_at')
            ->latest('updated_at')->limit(20)->get()
            ->map(fn (Mention $mention): array => [
                'from' => $mention->from_user_id === $user->id ? __('Du selbst') : ($mention->from->name ?? __('Jemand')),
                'title' => $mention->title ?: __('Ohne Titel'),
            ])->all());
    }
}
