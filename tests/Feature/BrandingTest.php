<?php

declare(strict_types=1);

use App\Livewire\Settings\BrandingPanel;
use App\Mail\TestMail;
use App\Models\User;
use App\Settings\Branding;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/*
 * The instance's own appearance: name, colour, logo, welcome text, legal
 * links and CSS. Nothing set, it is Snowfox Notes as it ships.
 */

/** A real PNG of the given size – without GD, which webspace often lacks. */
function pngOf(int $width, int $height): string
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $rows = str_repeat("\0".str_repeat("\x1a\x6f\xb9", $width), $height);

    return "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        .$chunk('IDAT', (string) gzcompress($rows))
        .$chunk('IEND', '');
}

function brandAs(string $name = 'Acme Notizen'): void
{
    app(Branding::class)->save($name, 'teal', "Willkommen bei Acme.\nFragen an Mira.", 'https://acme.example/impressum', 'https://acme.example/datenschutz', '.note-card { border-radius: 2px; }');
}

it('is Snowfox Notes as long as nothing is set', function (): void {
    $this->get(route('login'))->assertOk()
        ->assertSee('<title>Anmelden – Snowfox Notes</title>', false)
        ->assertSee('Snowfox Notes einrichten')
        ->assertSee('data-brand-accent="blue"', false)
        ->assertDontSee('legal-links', false)
        ->assertDontSee('brand-css', false);
    $this->get(route('manifest', 'blue'))->assertJsonPath('name', 'Snowfox Notes');
});

it('shows its own name, colour, welcome and legal links on the sign-in page and in the manifest', function (): void {
    User::factory()->create();
    brandAs();

    $this->get(route('login'))->assertOk()
        ->assertSee('<title>Anmelden – Acme Notizen</title>', false)
        ->assertSee('data-brand-name="Acme Notizen"', false)
        ->assertSee('data-brand-accent="teal"', false)
        ->assertSee('Willkommen bei Acme.<br />', false)
        ->assertSee('href="https://acme.example/impressum"', false)
        ->assertSee('<style id="brand-css">.note-card { border-radius: 2px; }</style>', false);
    $this->get(route('manifest', 'teal'))->assertJsonPath('name', 'Acme Notizen');
});

it('keeps the product name in the manual and says what the instance runs on', function (): void {
    brandAs();
    $this->actingAs(User::factory()->create());

    $this->get(route('help'))->assertOk()
        ->assertSee('<title>Hilfe – Acme Notizen</title>', false)
        ->assertSee('Acme Notizen läuft mit Snowfox Notes.')
        ->assertSee('So funktioniert Snowfox Notes');
});

it('names the instance in mails', function (): void {
    brandAs();

    expect((new TestMail)->envelope()->subject)->toBe('Testmail von Acme Notizen')
        ->and((new TestMail)->render())->toContain('Acme Notizen (');
});

it('keeps CSS inside its element and links to http(s) only', function (string $css): void {
    app(Branding::class)->save('', 'blue', '', 'javascript:alert(1)', 'https://ok.example/datenschutz', $css);

    $html = (string) $this->get(route('login'))->getContent();
    preg_match('#<style id="brand-css">(.*?)</style>#s', $html, $block);
    expect($html)->not->toContain('javascript:alert')->toContain('href="https://ok.example/datenschutz"')
        ->and($block[1] ?? '')->not->toContain('<')
        ->and(substr_count($html, '<script>alert(1)'))->toBe(0);
    expect(app(Branding::class)->imprintUrl())->toBeNull();
})->with([
    'plain' => 'a{color:red}</style><script>alert(1)</script>',
    // Taking out "</style" once would leave exactly that.
    'nested' => 'a{}</sty</stylele><script>alert(1)</script>',
    'comment' => 'a{}<!--</style><script>alert(1)</script>-->',
]);

it('saves through the settings – admins only', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(BrandingPanel::class)
        ->set('name', 'Familie Wagner')->set('accent', 'green')->set('imprintUrl', 'keine-adresse')
        ->call('save')->assertHasErrors('imprintUrl')->assertSee('Die Adresse für „Impressum“ muss mit https:// (oder http://) beginnen.');
    Livewire::test(BrandingPanel::class)
        ->set('name', 'Familie Wagner')->set('accent', 'green')->set('imprintUrl', '')
        ->call('save')->assertRedirect(route('settings', ['bereich' => 'branding']));

    expect(app(Branding::class)->name())->toBe('Familie Wagner')->and(app(Branding::class)->accent())->toBe('green');
});

it('takes a PNG logo, serves it to everyone with a stamp and refuses SVG', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(BrandingPanel::class)->set('logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))
        ->assertHasErrors('logo');
    Livewire::test(BrandingPanel::class)->set('logo', UploadedFile::fake()->createWithContent('klein.png', pngOf(8, 8)))
        ->assertHasErrors(['logo' => 'dimensions']);
    expect(app(Branding::class)->logoUrl())->toBeNull();

    Livewire::test(BrandingPanel::class)->set('logo', UploadedFile::fake()->createWithContent('logo.png', pngOf(64, 64)))->assertHasNoErrors();
    $url = (string) app(Branding::class)->logoUrl();
    expect($url)->toStartWith(route('brand.logo', 'png-'));

    auth()->logout();
    $this->get(route('login'))->assertSee('data-brand-logo="'.$url.'"', false)->assertSee('<link rel="icon" href="'.$url.'">', false);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
    $this->get(route('brand.logo', 'png-000000000000'))->assertNotFound();

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(BrandingPanel::class)->call('removeLogo');
    expect(app(Branding::class)->logoUrl())->toBeNull();
    $this->get($url)->assertNotFound();
});
