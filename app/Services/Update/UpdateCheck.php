<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Enums\SettingKey;
use App\Exceptions\UpdateCheckFailed;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Whether a newer version is out – it only tells. Installing stays a matter of
 * uploading the package under Settings → System, because packages are not
 * signed yet.
 *
 * Shared webspace has no cron, so the look runs lazily when an admin opens the
 * app, at most once a day and after the response has gone out. The feed
 * (config/notes.php) is GitHub's latest release of the source repository –
 * its tag is the version, such as `2026-11-02.1200-abc1234` – or any JSON with
 * `version` and `url`. Nothing goes along but what every web request carries.
 */
final readonly class UpdateCheck
{
    public function __construct(
        private InstanceSettings $settings,
        private Updater $updater,
    ) {}

    /** The feed's address – null when none is configured (or it is not https). */
    public function feed(): ?string
    {
        $feed = trim((string) config('notes.update_feed', ''));

        return str_starts_with($feed, 'https://') ? $feed : null;
    }

    public function enabled(): bool
    {
        return $this->feed() !== null && $this->settings->get(SettingKey::UpdateCheck) !== '0';
    }

    /** Switching it off also forgets what was found – no hint about a version nobody looks for any more. */
    public function setEnabled(bool $enabled): void
    {
        $this->settings->put(SettingKey::UpdateCheck, $enabled ? '1' : '0');
        if (! $enabled) {
            $this->settings->put(SettingKey::UpdateLatest, null);
        }
    }

    /** Unix time of the last look, successful or not. */
    public function checkedAt(): ?int
    {
        $at = (int) $this->settings->get(SettingKey::UpdateCheckedAt, '0');

        return $at > 0 ? $at : null;
    }

    /** The newest version the feed announced at the last look. */
    public function latest(): ?PublishedRelease
    {
        $stored = json_decode((string) $this->settings->get(SettingKey::UpdateLatest, ''), true);

        return is_array($stored) ? PublishedRelease::fromFeed($stored) : null;
    }

    /** That version, if it is newer than the running one. A development build is never told. */
    public function available(): ?PublishedRelease
    {
        $latest = $this->enabled() ? $this->latest() : null;

        return $latest !== null && Updater::isNewer($latest->version, $this->updater->version()) === true ? $latest : null;
    }

    /** Looks once per interval, after the response – called when an admin opens the app. */
    public function maybeCheck(): void
    {
        if (! $this->enabled() || $this->updater->isDevelopmentBuild()) {
            return;
        }
        $now = now()->getTimestamp();
        if ($now - ($this->checkedAt() ?? 0) < (int) config('notes.update_check.interval_seconds')) {
            return;
        }
        // Claimed before the look: two tabs opening at once ask once.
        $this->settings->put(SettingKey::UpdateCheckedAt, (string) $now);
        defer(function (): void {
            try {
                $this->check();
            } catch (Throwable) {
                // A feed that is away today is asked again tomorrow – nothing to bother anyone with.
            }
        });
    }

    /**
     * Asks the feed now and remembers the answer.
     *
     * @return PublishedRelease|null null when nothing is published there yet
     *
     * @throws UpdateCheckFailed
     */
    public function check(): ?PublishedRelease
    {
        $feed = $this->feed();
        if ($feed === null) {
            throw new UpdateCheckFailed(__('Es ist keine Adresse für neue Fassungen eingetragen (NOTES_UPDATE_FEED).'));
        }
        $this->settings->put(SettingKey::UpdateCheckedAt, (string) now()->getTimestamp());
        $host = (string) parse_url($feed, PHP_URL_HOST);
        try {
            $response = Http::timeout((int) config('notes.update_check.timeout_seconds'))
                ->withUserAgent('Snowfox-Notes')
                ->acceptJson()
                ->get($feed);
        } catch (ConnectionException $error) {
            throw new UpdateCheckFailed(__(':host ist gerade nicht erreichbar.', ['host' => $host]), $error);
        }
        // GitHub answers 404 while a repository has no release yet.
        if ($response->notFound()) {
            $this->settings->put(SettingKey::UpdateLatest, null);

            return null;
        }
        $release = $response->successful() && is_array($response->json()) ? PublishedRelease::fromFeed($response->json()) : null;
        if ($release === null) {
            throw new UpdateCheckFailed($response->successful()
                ? __('Die Antwort von :host war nicht zu verstehen.', ['host' => $host])
                : __(':host hat die Frage abgelehnt (HTTP :status).', ['host' => $host, 'status' => $response->status()]));
        }
        $this->settings->put(SettingKey::UpdateLatest, (string) json_encode($release->toArray()));

        return $release;
    }
}
