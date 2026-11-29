<?php

declare(strict_types=1);

namespace App\Settings;

use App\Enums\Language;
use App\Enums\SettingKey;
use App\Support\Locale;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Storage;

/**
 * How this instance presents itself: name, logo, colour, a word of welcome
 * on the sign-in page, links to imprint and privacy policy, and CSS of its
 * own. Nothing set: Snowfox Notes as it ships.
 *
 * Set under Einstellungen → Auftritt (App\Livewire\Settings\BrandingPanel).
 * The manual keeps its name: it explains Snowfox Notes, which the instance
 * runs on.
 */
#[Singleton]
final readonly class Branding
{
    public const PRODUCT = 'Snowfox Notes';

    public const DEFAULT_ACCENT = 'blue';

    public const NAME_MAX = 40;

    public const WELCOME_MAX = 600;

    public const CSS_MAX = 30_000;

    /** Kept on the local disk, outside the media library – the cleanup there would take it for unused. */
    private const LOGO_DIRECTORY = 'brand';

    public function __construct(private InstanceSettings $settings) {}

    public function name(): string
    {
        $name = trim((string) $this->settings->get(SettingKey::BrandName));

        return $name !== '' ? $name : self::PRODUCT;
    }

    /** Is it no longer called Snowfox Notes? Then the manual says what it runs on. */
    public function isRenamed(): bool
    {
        return $this->name() !== self::PRODUCT;
    }

    /**
     * A page title with the instance's name: `Hilfe – Snowfox Notes` becomes
     * `Hilfe – Acme Notizen`. The components name the product in their
     * #[Title]; the layout runs every title through here.
     */
    public function title(?string $title): string
    {
        return $title === null || $title === '' ? $this->name() : str_replace(self::PRODUCT, $this->name(), $title);
    }

    /** The colour accounts start with until they choose their own (resources/data/accents.json). */
    public function accent(): string
    {
        $accent = (string) $this->settings->get(SettingKey::BrandAccent);

        return array_key_exists($accent, self::palette()) ? $accent : self::DEFAULT_ACCENT;
    }

    /** @return array<string, array{light: array<string, string>, dark: array<string, string>}> id => both schemes */
    public static function palette(): array
    {
        static $palette = null;
        if ($palette === null) {
            /** @var list<array{id: string, light: array<string, string>, dark: array<string, string>}> $accents */
            $accents = json_decode((string) file_get_contents(resource_path('data/accents.json')), true);
            $palette = [];
            foreach ($accents as $accent) {
                $palette[$accent['id']] = ['light' => $accent['light'], 'dark' => $accent['dark']];
            }
        }

        return $palette;
    }

    /** Address of the logo – with a stamp, so a new one is never taken from the cache. Null: the Snowfox icon. */
    public function logoUrl(): ?string
    {
        $stamp = $this->logoStamp();

        return $stamp !== null ? route('brand.logo', $stamp) : null;
    }

    /** `png`, `jpg` or `webp` and a hash of the file – what the setting holds. */
    public function logoStamp(): ?string
    {
        $stamp = $this->settings->get(SettingKey::BrandLogo);

        return is_string($stamp) && preg_match('/^(png|jpg|webp)-[0-9a-f]{12}$/', $stamp) === 1 ? $stamp : null;
    }

    public function logoPath(): ?string
    {
        $stamp = $this->logoStamp();

        return $stamp !== null ? self::LOGO_DIRECTORY.'/logo.'.explode('-', $stamp)[0] : null;
    }

    /** Stores the logo – the uploaded file is already checked to be a PNG, JPEG or WebP. */
    public function setLogo(string $contents, string $extension): void
    {
        $this->forgetLogo();
        Storage::disk('local')->put(self::LOGO_DIRECTORY.'/logo.'.$extension, $contents);
        $this->settings->put(SettingKey::BrandLogo, $extension.'-'.substr(hash('sha256', $contents), 0, 12));
    }

    public function forgetLogo(): void
    {
        $path = $this->logoPath();
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
        $this->settings->put(SettingKey::BrandLogo, null);
    }

    /** A few sentences on the sign-in page – plain text, line breaks kept. */
    public function welcome(): ?string
    {
        $text = trim((string) $this->settings->get(SettingKey::BrandWelcome));

        return $text !== '' ? $text : null;
    }

    public function imprintUrl(): ?string
    {
        return $this->url(SettingKey::BrandImprintUrl);
    }

    public function privacyUrl(): ?string
    {
        return $this->url(SettingKey::BrandPrivacyUrl);
    }

    /**
     * The instance's own CSS, after the app's – so it wins. Admins only, and
     * on their own risk. It can never close the `<style>` it sits in.
     */
    public function css(): ?string
    {
        $css = trim((string) $this->settings->get(SettingKey::BrandCss));

        return $css !== '' ? self::containCss($css) : null;
    }

    /** For the settings field: the CSS exactly as the admin typed it. */
    public function cssAsEntered(): string
    {
        return (string) $this->settings->get(SettingKey::BrandCss);
    }

    /** @return list<array{id: string, label: string, swatch: string}> the accents to choose from, in their order – named in the current language */
    public static function accentOptions(): array
    {
        /** @var list<array{id: string, label: string, en?: string, swatch: string}> $accents */
        $accents = json_decode((string) file_get_contents(resource_path('data/accents.json')), true);
        $english = Locale::current() === Language::English;

        return array_map(fn (array $accent): array => [
            'id' => $accent['id'],
            'label' => $english && isset($accent['en']) ? $accent['en'] : $accent['label'],
            'swatch' => $accent['swatch'],
        ], $accents);
    }

    public function save(string $name, string $accent, string $welcome, string $imprintUrl, string $privacyUrl, string $css): void
    {
        $name = mb_substr(trim($name), 0, self::NAME_MAX);
        $this->settings->put(SettingKey::BrandName, $name === '' || $name === self::PRODUCT ? null : $name);
        $this->settings->put(SettingKey::BrandAccent, array_key_exists($accent, self::palette()) && $accent !== self::DEFAULT_ACCENT ? $accent : null);
        $welcome = mb_substr(trim($welcome), 0, self::WELCOME_MAX);
        $this->settings->put(SettingKey::BrandWelcome, $welcome !== '' ? $welcome : null);
        $this->settings->put(SettingKey::BrandImprintUrl, self::cleanUrl($imprintUrl));
        $this->settings->put(SettingKey::BrandPrivacyUrl, self::cleanUrl($privacyUrl));
        $css = mb_substr(trim($css), 0, self::CSS_MAX);
        $this->settings->put(SettingKey::BrandCss, $css !== '' ? $css : null);
    }

    /** Only http(s) – a `javascript:` link must not end up on the sign-in page. */
    public static function cleanUrl(string $url): ?string
    {
        $url = trim($url);

        return $url !== '' && preg_match('#^https?://[^\s<>"]+$#i', $url) === 1 ? $url : null;
    }

    /**
     * Nothing in it can end the surrounding `<style>` element: every `<` becomes
     * the CSS escape `\3c ` – the same character to CSS, never markup to HTML.
     * Removing patterns would not do: `</sty</stylele>` turns into `</style>`.
     */
    public static function containCss(string $css): string
    {
        return str_replace('<', '\3c ', $css);
    }

    private function url(SettingKey $key): ?string
    {
        return self::cleanUrl((string) $this->settings->get($key));
    }
}
