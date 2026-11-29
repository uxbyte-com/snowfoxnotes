<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Exceptions\BlockedAddress;
use App\Support\Network\OutboundAddress;
use App\Support\SafeUrl;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * The copy of a backup away from the server: a WebDAV folder – Nextcloud,
 * ownCloud, a storage box, a NAS. Plain HTTP with Basic auth, nothing to
 * install; a backup that only lives on the machine it backs up is no backup.
 *
 * @phpstan-type Target array{url:string, user:string, password:string}
 */
final class Offsite
{
    /** Long enough for a large backup on a slow line – the upload streams, memory stays calm. */
    private const UPLOAD_SECONDS = 3600;

    private const CHECK_SECONDS = 15;

    /**
     * Can the folder be reached with these credentials? Null when it can,
     * else what went wrong, in a sentence.
     *
     * @param  Target  $target
     */
    public function check(array $target): ?string
    {
        if (SafeUrl::https($target['url']) === '') {
            return __('Die Adresse muss mit https:// beginnen.');
        }
        try {
            $response = $this->client($target, self::CHECK_SECONDS)
                ->withHeaders(['Depth' => '0'])
                ->send('PROPFIND', $target['url'].'/');
        } catch (BlockedAddress $blocked) {
            return $blocked->getMessage();
        } catch (Throwable) {
            return __('Der Server war nicht erreichbar.');
        }

        return $this->problem($response);
    }

    /**
     * @param  Target  $target
     *
     * @throws RuntimeException with a sentence for the settings
     */
    public function upload(array $target, string $path, string $name): void
    {
        if (SafeUrl::https($target['url']) === '') {
            throw new RuntimeException(__('Die Adresse muss mit https:// beginnen.'));
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException(__('Die Sicherung ließ sich nicht lesen.'));
        }
        try {
            @set_time_limit(0);
            $response = $this->client($target, self::UPLOAD_SECONDS)
                ->withHeaders(['Content-Type' => 'application/zip', 'Content-Length' => (string) filesize($path)])
                ->send('PUT', $target['url'].'/'.rawurlencode($name), ['body' => $handle]);
        } catch (Throwable) {
            throw new RuntimeException(__('Der Server war nicht erreichbar.'));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
        $problem = $this->problem($response);
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
    }

    /**
     * Removes an old copy – when the server's own one goes. Best effort: a
     * copy left behind is better than a backup run that fails on it.
     *
     * @param  Target  $target
     */
    public function delete(array $target, string $name): void
    {
        if (SafeUrl::https($target['url']) === '') {
            return;
        }
        try {
            $this->client($target, self::CHECK_SECONDS)->delete($target['url'].'/'.rawurlencode($name));
        } catch (Throwable) {
            // See above.
        }
    }

    /** @param  Target  $target */
    private function client(array $target, int $seconds): PendingRequest
    {
        return Http::withBasicAuth($target['user'], $target['password'])->timeout($seconds)->connectTimeout(10)
            ->withOptions(OutboundAddress::options($target['url'], OutboundAddress::privateNetworksAllowed()));
    }

    private function problem(Response $response): ?string
    {
        $status = $response->status();
        if ($response->successful()) {
            return null;
        }
        if ($status === 401 || $status === 403) {
            return __('Name oder Passwort stimmen nicht – oder das Konto darf dort nicht schreiben.');
        }
        if ($status === 404) {
            return __('Den Ordner gibt es dort nicht. Lege ihn zuerst an.');
        }
        if ($status === 507) {
            return __('Dort ist kein Platz mehr.');
        }

        return __('Der Server antwortete mit :status.', ['status' => $status]);
    }
}
