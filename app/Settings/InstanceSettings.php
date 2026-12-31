<?php

declare(strict_types=1);

namespace App\Settings;

use App\Enums\AiProvider;
use App\Enums\BackupInterval;
use App\Enums\InviteRole;
use App\Enums\Language;
use App\Enums\MailSecurity;
use App\Enums\OcrMode;
use App\Enums\SettingKey;
use App\Enums\TrashPeriod;
use App\Models\AppSetting;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Settings shared by the whole instance – invite code, trash period, AI models
 * and keys, OCR pause, sending mail. Device preferences (appearance, font size …) are not
 * here but in the browser.
 *
 * Values are read once per request and cached, hence a singleton.
 */
#[Singleton]
final class InstanceSettings
{
    /** Readable aloud: no easily confused characters. */
    private const INVITE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const INVITE_LENGTH = 8;

    /** Automatic backups kept on the server unless the admin chooses otherwise – a week of daily ones. */
    public const DEFAULT_BACKUPS_KEPT = 7;

    public const MAX_BACKUPS_KEPT = 60;

    /** @var array<string, string|null> */
    private array $cache = [];

    public function get(SettingKey $key, ?string $default = null): ?string
    {
        if (! array_key_exists($key->value, $this->cache)) {
            $this->cache[$key->value] = AppSetting::query()->whereKey($key->value)->value('value');
        }

        return $this->cache[$key->value] ?? $default;
    }

    /** Stores a value; `null` removes the setting. */
    public function put(SettingKey $key, ?string $value): void
    {
        if ($value === null) {
            AppSetting::query()->whereKey($key->value)->delete();
        } else {
            AppSetting::query()->updateOrInsert(['key' => $key->value], ['value' => $value]);
        }
        $this->cache[$key->value] = $value;
    }

    /** A fresh instance draws its own – unless the .env sets one (NOTES_DEFAULT_INVITE_CODE). */
    public function inviteCode(): string
    {
        $code = $this->get(SettingKey::InviteCode);
        if ($code !== null && $code !== '') {
            return $code;
        }
        $default = strtoupper(trim((string) config('notes.default_invite_code')));
        if ($default === '') {
            return $this->renewInviteCode();
        }
        $this->put(SettingKey::InviteCode, $default);

        return $default;
    }

    /** Creates and stores a fresh invite code like `ABCD-EF23`. */
    public function renewInviteCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::INVITE_LENGTH; $i++) {
            $code .= self::INVITE_ALPHABET[random_int(0, strlen(self::INVITE_ALPHABET) - 1)];
            if ($i === self::INVITE_LENGTH / 2 - 1) {
                $code .= '-';
            }
        }
        $this->put(SettingKey::InviteCode, $code);

        return $code;
    }

    /** Case and surrounding spaces do not matter when typing the code. */
    public function matchesInviteCode(string $code): bool
    {
        return hash_equals($this->inviteCode(), strtoupper(trim($code)));
    }

    public function inviteRole(): InviteRole
    {
        return InviteRole::tryFrom((string) $this->get(SettingKey::InviteRole)) ?? InviteRole::Reader;
    }

    public function setInviteRole(InviteRole $role): void
    {
        $this->put(SettingKey::InviteRole, $role->value);
    }

    /** May AI apps connect via MCP? Off until an admin switches it on. */
    public function mcpEnabled(): bool
    {
        return $this->get(SettingKey::McpEnabled) === '1';
    }

    public function setMcpEnabled(bool $enabled): void
    {
        $this->put(SettingKey::McpEnabled, $enabled ? '1' : '0');
    }

    public function trashPeriod(): TrashPeriod
    {
        return TrashPeriod::fromStored($this->get(SettingKey::TrashDays));
    }

    /** Changing the period purges right away on the next occasion. */
    public function setTrashPeriod(TrashPeriod $period): void
    {
        $this->put(SettingKey::TrashDays, (string) $period->value);
        $this->put(SettingKey::PurgedAt, '0');
    }

    /** Unix time of the last trash purge; 0 = never. */
    public function lastPurgeAt(): int
    {
        return (int) $this->get(SettingKey::PurgedAt, '0');
    }

    public function markPurged(int $at): void
    {
        $this->put(SettingKey::PurgedAt, (string) $at);
    }

    /** The language the instance chose – null on a fresh one, which follows the browser (App\Support\Locale). */
    public function language(): ?Language
    {
        return Language::tryFrom((string) $this->get(SettingKey::Language));
    }

    public function setLanguage(Language $language): void
    {
        $this->put(SettingKey::Language, $language->value);
    }

    /** @return array{at: Carbon, by: string}|null the last backup of the whole instance, and who took it */
    public function lastFullBackup(): ?array
    {
        $at = (int) $this->get(SettingKey::FullBackupAt, '0');

        return $at > 0 ? ['at' => Carbon::createFromTimestamp($at), 'by' => $this->get(SettingKey::FullBackupBy) ?: __('jemandem')] : null;
    }

    public function markFullBackup(string $by): void
    {
        $this->put(SettingKey::FullBackupAt, (string) now()->getTimestamp());
        $this->put(SettingKey::FullBackupBy, $by);
    }

    /** Who answers in the AI-Assistant – null while it is off, which is how every instance starts. */
    public function chatProvider(): ?AiProvider
    {
        return AiProvider::tryFrom((string) $this->get(SettingKey::AiChatProvider));
    }

    /** Another service also means its own model: the stored one was meant for the old service. */
    public function setChatProvider(?AiProvider $provider): void
    {
        if ($provider !== $this->chatProvider()) {
            $this->put(SettingKey::AiModel, null);
        }
        $this->put(SettingKey::AiChatProvider, $provider?->value);
    }

    /** The model id for the chat – what an admin chose, or the service's default. */
    public function chatModel(): ?string
    {
        return $this->chosenModel(SettingKey::AiModel) ?? $this->chatProvider()?->defaultChatModel();
    }

    public function setChatModel(string $model): void
    {
        $this->put(SettingKey::AiModel, trim($model) === '' ? null : trim($model));
    }

    /** Who takes dictation – null while dictation is off. */
    public function transcribeProvider(): ?AiProvider
    {
        return AiProvider::tryFrom((string) $this->get(SettingKey::AiTranscribeProvider));
    }

    public function setTranscribeProvider(?AiProvider $provider): void
    {
        if ($provider !== $this->transcribeProvider()) {
            $this->put(SettingKey::TranscribeModel, null);
        }
        $this->put(SettingKey::AiTranscribeProvider, $provider?->value);
    }

    public function transcribeModel(): ?string
    {
        return $this->chosenModel(SettingKey::TranscribeModel) ?? $this->transcribeProvider()?->defaultTranscribeModel();
    }

    public function setTranscribeModel(string $model): void
    {
        $this->put(SettingKey::TranscribeModel, trim($model) === '' ? null : trim($model));
    }

    /** The address of the own server, without a trailing slash. */
    public function localUrl(): ?string
    {
        $url = rtrim(trim((string) $this->get(SettingKey::AiLocalUrl, '')), '/');

        return $url === '' ? null : $url;
    }

    public function setLocalUrl(string $url): void
    {
        $url = rtrim(trim($url), '/');
        $this->put(SettingKey::AiLocalUrl, $url === '' ? null : $url);
    }

    /** Where requests to the service go – null for an own server without an address. */
    public function baseUrl(AiProvider $provider): ?string
    {
        return $provider->fixedUrl() ?? $this->localUrl();
    }

    /** Address and, where one is needed, a key – enough to send a request. */
    public function isReachable(AiProvider $provider): bool
    {
        return $this->baseUrl($provider) !== null && (! $provider->needsKey() || $this->hasSecret($provider));
    }

    /** Whether the AI-Assistant is on: a service is chosen, can be reached and has a model. */
    public function assistantOn(): bool
    {
        $provider = $this->chatProvider();

        return $provider !== null && $this->isReachable($provider) && $this->chatModel() !== null;
    }

    /** Whether dictation is on – the same three things for the dictation service. */
    public function dictationOn(): bool
    {
        $provider = $this->transcribeProvider();

        return $provider !== null && $this->isReachable($provider) && $this->transcribeModel() !== null;
    }

    /** The decrypted API key – stored encrypted and never handed out again; otherwise the one from the environment. */
    public function secret(AiProvider $provider): ?string
    {
        return $this->decrypted($provider->secretKey()) ?? $provider->configuredKey();
    }

    public function hasSecret(AiProvider $provider): bool
    {
        return $this->secret($provider) !== null;
    }

    /** Stores the key encrypted; an empty value removes it. */
    public function setSecret(AiProvider $provider, string $value): void
    {
        $this->putEncrypted($provider->secretKey(), $value);
    }

    /** The SMTP access – null while no server is entered. */
    public function mail(): ?MailSettings
    {
        $host = $this->get(SettingKey::MailHost);
        if ($host === null || $host === '') {
            return null;
        }
        $security = MailSecurity::tryFrom((string) $this->get(SettingKey::MailSecurity)) ?? MailSecurity::StartTls;

        return new MailSettings(
            host: $host,
            port: (int) ($this->get(SettingKey::MailPort) ?? $security->defaultPort()),
            security: $security,
            username: (string) $this->get(SettingKey::MailUsername, ''),
            password: $this->decrypted(SettingKey::MailPassword),
            fromAddress: (string) $this->get(SettingKey::MailFromAddress, ''),
            fromName: (string) $this->get(SettingKey::MailFromName, ''),
        );
    }

    /**
     * Stores the SMTP access. `$password` null keeps the stored one – it is
     * never shown, so an empty field means "unchanged".
     */
    public function setMail(string $host, int $port, MailSecurity $security, string $username, ?string $password, string $fromAddress, string $fromName): void
    {
        $this->put(SettingKey::MailHost, trim($host));
        $this->put(SettingKey::MailPort, (string) $port);
        $this->put(SettingKey::MailSecurity, $security->value);
        $this->put(SettingKey::MailUsername, trim($username));
        if ($password !== null) {
            $this->putEncrypted(SettingKey::MailPassword, $password);
        }
        $this->put(SettingKey::MailFromAddress, mb_strtolower(trim($fromAddress)));
        $this->put(SettingKey::MailFromName, trim($fromName));
    }

    public function forgetMail(): void
    {
        foreach ([SettingKey::MailHost, SettingKey::MailPort, SettingKey::MailSecurity, SettingKey::MailUsername, SettingKey::MailPassword, SettingKey::MailFromAddress, SettingKey::MailFromName] as $key) {
            $this->put($key, null);
        }
    }

    /** Who reads scanned pages. Unset: the browser, so nothing leaves the instance unless an admin says so. */
    public function ocrMode(): OcrMode
    {
        return OcrMode::tryFrom((string) $this->get(SettingKey::OcrMode)) ?? OcrMode::Browser;
    }

    public function setOcrMode(OcrMode $mode): void
    {
        $this->put(SettingKey::OcrMode, $mode->value);
    }

    /** May PDFs of restricted folders go to Mistral? Off until an admin switches it on. */
    public function ocrSendsPrivate(): bool
    {
        return $this->get(SettingKey::OcrPrivate) === '1';
    }

    public function setOcrSendsPrivate(bool $allowed): void
    {
        $this->put(SettingKey::OcrPrivate, $allowed ? '1' : '0');
    }

    public function isOcrPaused(): bool
    {
        return (int) $this->get(SettingKey::OcrPausedUntil, '0') > time();
    }

    /** Why recognition rests – only while it does. */
    public function ocrPauseReason(): ?string
    {
        return $this->isOcrPaused() ? $this->get(SettingKey::OcrPauseReason) : null;
    }

    public function pauseOcr(int $seconds, string $reason): void
    {
        $this->put(SettingKey::OcrPausedUntil, (string) (time() + $seconds));
        $this->put(SettingKey::OcrPauseReason, mb_substr($reason, 0, 300));
    }

    public function resumeOcr(): void
    {
        $this->put(SettingKey::OcrPausedUntil, '0');
        $this->put(SettingKey::OcrPauseReason, null);
    }

    /** How often the instance backs itself up (App\Services\Backup\AutoBackup). */
    public function backupInterval(): BackupInterval
    {
        return BackupInterval::fromStored($this->get(SettingKey::AutoBackupEvery));
    }

    /** How many automatic backups stay on the server – the oldest go first. */
    public function backupsToKeep(): int
    {
        return max(1, min(self::MAX_BACKUPS_KEPT, (int) $this->get(SettingKey::AutoBackupKeep, (string) self::DEFAULT_BACKUPS_KEPT)));
    }

    public function setAutoBackup(BackupInterval $interval, int $keep): void
    {
        $this->put(SettingKey::AutoBackupEvery, $interval->value);
        $this->put(SettingKey::AutoBackupKeep, (string) max(1, min(self::MAX_BACKUPS_KEPT, $keep)));
    }

    /**
     * Where a copy of every automatic backup goes – a WebDAV folder (Nextcloud, a storage box, a NAS).
     *
     * @return array{url:string, user:string, password:string}|null
     */
    public function offsite(): ?array
    {
        $url = (string) $this->get(SettingKey::OffsiteUrl);

        return $url === '' ? null : ['url' => $url, 'user' => (string) $this->get(SettingKey::OffsiteUser), 'password' => (string) $this->decrypted(SettingKey::OffsitePassword)];
    }

    /** `$password` null keeps the stored one; an empty address switches the copy off. */
    public function setOffsite(string $url, string $user, ?string $password): void
    {
        $url = trim($url);
        $this->put(SettingKey::OffsiteUrl, $url === '' ? null : rtrim($url, '/'));
        $this->put(SettingKey::OffsiteUser, $url === '' ? null : trim($user));
        if ($url === '') {
            $this->put(SettingKey::OffsitePassword, null);
        } elseif ($password !== null) {
            $this->putEncrypted(SettingKey::OffsitePassword, $password);
        }
    }

    /** The private half of the push key pair (PEM) – stored encrypted (App\Services\Push\Vapid). */
    public function vapidPrivateKey(): ?string
    {
        return $this->decrypted(SettingKey::VapidPrivate);
    }

    public function setVapidKeys(string $public, string $privatePem): void
    {
        $this->put(SettingKey::VapidPublic, $public);
        $this->putEncrypted(SettingKey::VapidPrivate, $privatePem);
    }

    private function chosenModel(SettingKey $key): ?string
    {
        $model = trim((string) $this->get($key, ''));

        return $model === '' ? null : $model;
    }

    private function decrypted(SettingKey $key): ?string
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            // APP_KEY changed: the secret is lost and has to be entered again.
            return null;
        }
    }

    /** An empty value removes the secret. */
    private function putEncrypted(SettingKey $key, string $value): void
    {
        $value = trim($value);
        $this->put($key, $value === '' ? null : Crypt::encryptString($value));
    }
}
