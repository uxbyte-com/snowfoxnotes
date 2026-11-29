<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SettingKey;
use App\Services\Backup\AutoBackup;
use App\Services\Reminders\Reminders;
use App\Settings\InstanceSettings;
use Illuminate\Support\Str;

/**
 * What has to happen at certain times – the morning reminders, the automatic
 * backup. Shared webspace often has no cron, so three ways lead here: a cron
 * service calling the secret tick address (App\Http\Controllers\TickController),
 * `php artisan notes:tick` from a real cron, and the requests of people
 * working here (App\Http\Middleware\RunDueWork) – the last one only when
 * someone happens to be around.
 */
final readonly class Clock
{
    public function __construct(
        private InstanceSettings $settings,
        private Reminders $reminders,
        private AutoBackup $backup,
    ) {}

    /**
     * One tick: reminders that are due, and a step of the backup – or all of
     * it when `$backupSeconds` is null.
     */
    public function tick(?float $backupSeconds): void
    {
        $this->settings->put(SettingKey::TickAt, (string) now()->getTimestamp());
        $this->reminders->sendDue();
        if ($this->backup->running() || $this->backup->due()) {
            $this->backup->work($backupSeconds);
        }
    }

    /** On an ordinary request – after the response, and cheap when nothing is due. */
    public function afterRequest(): void
    {
        $this->backup->maybeRun();
        $this->reminders->maybeSend();
    }

    /** The secret part of the tick address – made on first use. */
    public function token(): string
    {
        $token = $this->settings->get(SettingKey::TickToken);
        if ($token === null || $token === '') {
            $token = $this->renewToken();
        }

        return $token;
    }

    public function renewToken(): string
    {
        $token = Str::random(40);
        $this->settings->put(SettingKey::TickToken, $token);

        return $token;
    }

    public function accepts(string $token): bool
    {
        $known = $this->settings->get(SettingKey::TickToken);

        return $known !== null && $known !== '' && hash_equals($known, $token);
    }

    /** When the clock last ticked from outside – 0 for never. */
    public function lastTick(): int
    {
        return (int) $this->settings->get(SettingKey::TickAt, '0');
    }
}
