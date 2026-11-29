<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Exceptions\ImportRejected;
use App\Models\Template;
use App\Support\Locale;
use App\Support\Network\OutboundAddress;
use App\Support\SafeUrl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The online catalog of template packages (`notes.template_catalog`): a JSON
 * list on a website, asked only when someone opens the marketplace in the
 * template gallery – never in the background.
 *
 *     {"packages": [{"id": "…", "name": "…", "description": "…", "author": "…",
 *       "language": "de", "templates": 12, "category": "Journaling",
 *       "image": "https://…/bild.webp",                 – optional: a picture for the gallery
 *       "preview": "## Markdown …",                     – optional: a sample of the content
 *       "contents": ["Tagebuch", "Wochenrückblick"],    – optional: what is inside
 *       "price": "9 €", "url": "https://shop…",       – to buy: a link to the shop
 *       "download": "https://…/paket.zip"}]}           – free: read in right away
 *
 * A bought package arrives as a file and is read in under Pakete. Addresses
 * must be https – in local development also http on this machine, to try a
 * catalog out; the downloaded package must carry the id the catalog names.
 */
final readonly class TemplateCatalog
{
    private const CACHE_SECONDS = 3600;

    private const TIMEOUT_SECONDS = 8;

    private const MAX_PACKAGE_BYTES = 50 * 1024 * 1024;

    private const MAX_ENTRIES = 200;

    private const MAX_PREVIEW = 4000;

    private const MAX_CONTENTS = 50;

    public function __construct(private TemplatePackages $packages) {}

    /** The catalog's address – null when none is configured (or it is not https). */
    public function url(): ?string
    {
        $url = SafeUrl::https(trim((string) config('notes.template_catalog')));

        return $url !== '' ? $url : null;
    }

    /** The host it asks – said in the gallery before it does. */
    public function host(): string
    {
        return (string) parse_url((string) $this->url(), PHP_URL_HOST);
    }

    /**
     * The packages for the current language – those without one too.
     *
     * @return list<array{id: string, name: string, description: string, author: string, templates: int, price: string, url: string, download: string, category: string, image: string, preview: string, contents: list<string>, added: bool}>
     *
     * @throws ImportRejected when the catalog cannot be reached
     */
    public function packages(): array
    {
        $url = $this->url();
        if ($url === null) {
            return [];
        }
        $entries = Cache::remember('template-catalog:2:'.md5($url), self::CACHE_SECONDS, fn (): array => $this->fetch($url));
        $language = Locale::current()->value;
        $added = Template::whereNotNull('package')->distinct()->pluck('package')->flip();

        return array_values(array_map(
            fn (array $entry): array => $entry + ['added' => $added->has($entry['id'])],
            array_filter($entries, fn (array $entry): bool => $entry['language'] === '' || $entry['language'] === $language),
        ));
    }

    /** A free package from the catalog, read in. */
    public function install(string $id): TemplatePackageResult
    {
        $entry = collect($this->packages())->firstWhere('id', $id);
        if ($entry === null || $entry['download'] === '' || $entry['price'] !== '') {
            throw new ImportRejected(__('Dieses Paket gibt es nur im Shop.'));
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'tpl');
        try {
            try {
                // The catalog names it – a third party: only public addresses, no redirects.
                $response = Http::timeout(self::TIMEOUT_SECONDS * 4)->withOptions([...OutboundAddress::options($entry['download'], false), 'sink' => $path])->get($entry['download']);
            } catch (Throwable) {
                throw new ImportRejected(__('Das Paket lässt sich gerade nicht laden.'));
            }
            if (! $response->successful() || (int) filesize($path) > self::MAX_PACKAGE_BYTES) {
                throw new ImportRejected(__('Das Paket lässt sich gerade nicht laden.'));
            }
            $result = $this->packages->install($path);
            if (! Template::where('package', $id)->exists()) {
                throw new ImportRejected(__('Das Paket passt nicht zu seinem Eintrag im Katalog.'));
            }

            return $result;
        } finally {
            @unlink($path);
        }
    }

    /** @return list<array{id: string, name: string, description: string, author: string, language: string, templates: int, price: string, url: string, download: string, category: string, image: string, preview: string, contents: list<string>}> */
    private function fetch(string $url): array
    {
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->acceptJson()->withOptions(OutboundAddress::options($url, OutboundAddress::privateNetworksAllowed()))->get($url);
        } catch (Throwable) {
            throw new ImportRejected(__('Der Katalog ist gerade nicht erreichbar.'));
        }
        $data = $response->successful() ? $response->json() : null;
        if (! is_array($data) || ! is_array($data['packages'] ?? null)) {
            throw new ImportRejected(__('Der Katalog ist gerade nicht erreichbar.'));
        }
        $entries = [];
        foreach (array_slice(array_values($data['packages']), 0, self::MAX_ENTRIES) as $row) {
            $id = is_array($row) && is_string($row['id'] ?? null) ? $row['id'] : '';
            if (preg_match('/^[a-z0-9][a-z0-9._-]{0,119}$/', $id) !== 1) {
                continue;
            }
            $entries[] = [
                'id' => $id,
                'name' => mb_substr(self::text($row['name'] ?? null) ?: $id, 0, 200),
                'description' => mb_substr(self::text($row['description'] ?? null), 0, 500),
                'author' => mb_substr(self::text($row['author'] ?? null), 0, 100),
                'language' => mb_substr(self::text($row['language'] ?? null), 0, 5),
                'templates' => max(0, (int) ($row['templates'] ?? 0)),
                'price' => mb_substr(self::text($row['price'] ?? null), 0, 40),
                'url' => SafeUrl::https($row['url'] ?? null),
                'download' => SafeUrl::https($row['download'] ?? null),
                // For the gallery: a picture, a sample of the content, the names of what is inside.
                'category' => mb_substr(self::text($row['category'] ?? null), 0, 60),
                'image' => SafeUrl::https($row['image'] ?? null),
                'preview' => mb_substr(self::text($row['preview'] ?? null), 0, self::MAX_PREVIEW),
                'contents' => array_values(array_map(
                    fn (string $name): string => mb_substr(trim($name), 0, 120),
                    array_slice(array_filter(is_array($row['contents'] ?? null) ? $row['contents'] : [], 'is_string'), 0, self::MAX_CONTENTS),
                )),
            ];
        }

        return $entries;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
