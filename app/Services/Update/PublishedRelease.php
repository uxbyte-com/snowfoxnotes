<?php

declare(strict_types=1);

namespace App\Services\Update;

/** A version announced by the update feed, and where its package is. */
final readonly class PublishedRelease
{
    /** What a version may look like – it lands in the settings page and in a confirmation text. */
    private const VERSION = '/^[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}$/';

    public function __construct(
        public string $version,
        public string $url,
    ) {}

    /**
     * Reads GitHub's "latest release" (`tag_name`, `html_url`) or a plain feed
     * (`version`, `url`). Null for anything else – also for a link that is not https.
     *
     * @param  array<mixed>  $data
     */
    public static function fromFeed(array $data): ?self
    {
        $version = $data['tag_name'] ?? $data['version'] ?? null;
        // GitHub's `url` points to its API – the page for people is `html_url`.
        $url = $data['html_url'] ?? $data['url'] ?? null;
        if (! is_string($version) || ! is_string($url)) {
            return null;
        }
        $version = ltrim(trim($version), 'vV');
        if (preg_match(self::VERSION, $version) !== 1 || ! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return new self($version, $url);
    }

    /** @return array{version:string, url:string} */
    public function toArray(): array
    {
        return ['version' => $this->version, 'url' => $this->url];
    }
}
