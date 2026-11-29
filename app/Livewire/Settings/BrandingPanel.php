<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Language;
use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Settings\Branding;
use App\Settings\InstanceSettings;
use App\Support\Locale;
use Closure;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Settings → Auftritt: what the instance is called and how it looks – for
 * everyone who works with it (App\Settings\Branding). Everything empty: Snowfox
 * Notes as it ships. Admins only.
 */
#[RequiresRole(Role::Admin)]
final class BrandingPanel extends Component
{
    use ReportsOutcome;
    use WithFileUploads;

    /** Kilobytes – a logo is small; sign-in page and sidebar show it at most a few dozen pixels wide. */
    private const LOGO_KILOBYTES = 1024;

    public string $name = '';

    public string $accent = Branding::DEFAULT_ACCENT;

    public string $welcome = '';

    public string $imprintUrl = '';

    public string $privacyUrl = '';

    public string $css = '';

    /** An uploaded logo – stored as soon as it has arrived. */
    public ?TemporaryUploadedFile $logo = null;

    public function mount(Branding $branding): void
    {
        $this->name = $branding->isRenamed() ? $branding->name() : '';
        $this->accent = $branding->accent();
        $this->welcome = $branding->welcome() ?? '';
        $this->imprintUrl = $branding->imprintUrl() ?? '';
        $this->privacyUrl = $branding->privacyUrl() ?? '';
        $this->css = $branding->cssAsEntered();
    }

    public function save(Branding $branding): void
    {
        $web = fn (string $label): Closure => function (string $field, mixed $value, Closure $fail) use ($label): void {
            if (Branding::cleanUrl((string) $value) === null) {
                $fail(__('Die Adresse für „:label“ muss mit https:// (oder http://) beginnen.', ['label' => $label]));
            }
        };
        $this->validate(['imprintUrl' => [$web(__('Impressum'))], 'privacyUrl' => [$web(__('Datenschutz'))]]);
        $branding->save($this->name, $this->accent, $this->welcome, $this->imprintUrl, $this->privacyUrl, $this->css);
        // Name, colour and CSS sit in the page's frame – only a new page shows them everywhere.
        session()->flash('brandingSaved', true);
        $this->redirectRoute('settings', ['bereich' => 'branding']);
    }

    /** PNG, JPEG or WebP – no SVG: it can carry scripts, and the logo is shown to everyone. */
    public function updatedLogo(Branding $branding): void
    {
        $this->validate(['logo' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:'.self::LOGO_KILOBYTES, 'dimensions:min_width=32,min_height=32']], [
            'logo.mimes' => __('Das Logo muss eine PNG-, JPEG- oder WebP-Datei sein.'),
            'logo.image' => __('Das Logo muss eine PNG-, JPEG- oder WebP-Datei sein.'),
            'logo.max' => __('Das Logo darf höchstens 1 MB groß sein.'),
            'logo.dimensions' => __('Das Logo braucht mindestens 32 × 32 Pixel – besser 512 × 512.'),
        ]);
        $file = $this->logo;
        $this->logo = null;
        if ($file === null) {
            return;
        }
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $branding->setLogo((string) $file->get(), $extension);
        session()->flash('brandingSaved', true);
        $this->redirectRoute('settings', ['bereich' => 'branding']);
    }

    public function removeLogo(Branding $branding): void
    {
        $branding->forgetLogo();
        session()->flash('brandingSaved', true);
        $this->redirectRoute('settings', ['bereich' => 'branding']);
    }

    /** The language of the instance: the sign-in page, mails to nobody in particular, accounts that chose none. */
    public function setLanguage(InstanceSettings $settings, string $code): void
    {
        $language = Language::tryFrom($code);
        if ($language === null) {
            return;
        }
        $settings->setLanguage($language);
        session()->flash('brandingSaved', true);
        $this->redirectRoute('settings', ['bereich' => 'branding']);
    }

    public function render(Branding $branding, InstanceSettings $settings): View
    {
        if (session('brandingSaved') === true && $this->message === null) {
            $this->succeed(__('Gespeichert – so sieht deine Instanz jetzt für alle aus.'));
        }

        return view('livewire.settings.branding', [
            'logoUrl' => $branding->logoUrl(),
            'accents' => Branding::accentOptions(),
            'product' => Branding::PRODUCT,
            'instanceLanguage' => $settings->language() ?? Locale::current(),
        ]);
    }
}
