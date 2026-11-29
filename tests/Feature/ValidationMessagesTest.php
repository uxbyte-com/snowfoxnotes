<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Livewire\Settings\AccountPanel;
use App\Livewire\Settings\BrandingPanel;
use App\Livewire\Settings\MailPanel;
use App\Livewire\TemplateGallery;
use App\Models\Template;
use App\Models\User;
use App\Settings\InstanceSettings;
use Database\Factories\UserFactory;
use Livewire\Livewire;

/*
 * What Laravel's own rules say reaches people as a sentence in their language,
 * never as a key such as validation.required.
 */

beforeEach(function (): void {
    $this->signIn(User::factory()->admin()->create());
});

it('says what is wrong in German, not as a key', function (): void {
    $template = Template::create(['name' => 'Tagebuch']);

    Livewire::test(TemplateGallery::class)
        ->call('edit', $template->id)
        ->set('name', '')
        ->call('save')
        ->assertHasErrors('name')
        ->assertSee('Das fehlt noch.')
        ->assertDontSee('validation.');
});

it('shows at the field what is wrong with the mail settings', function (): void {
    Livewire::test(MailPanel::class)
        ->set('host', ' ')->set('security', 'gibtsnicht')->set('port', 70000)->set('username', 'kein-absender')
        ->call('save')
        ->assertHasErrors(['host', 'port', 'security', 'username'])
        ->assertSee('Gib den SMTP-Server an, etwa smtp.example.org.')
        ->assertSee('Der Port liegt zwischen 1 und 65535.')
        ->assertSee('Wähle, wie die Verbindung verschlüsselt wird.');
    expect(app(InstanceSettings::class)->mail())->toBeNull();

    Livewire::test(MailPanel::class)->set('testTo', 'keine-adresse')->call('sendTest')
        ->assertHasErrors('testTo')->assertSee('Gib die Adresse an, an die die Testmail gehen soll.');
});

it('takes a sender with spaces around it, and an own address beside any user name', function (): void {
    Livewire::test(MailPanel::class)
        ->set('host', 'smtp.example.org')->set('port', 587)->set('security', 'starttls')
        ->set('username', 'konto-4711')->set('fromAddress', ' notizen@example.org ')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(InstanceSettings::class)->mail()?->fromAddress)->toBe('notizen@example.org');
});

it('shows at the field that a link in the branding is no web address', function (): void {
    Livewire::test(BrandingPanel::class)->set('imprintUrl', 'javascript:alert(1)')->set('privacyUrl', '')->call('save')
        ->assertHasErrors('imprintUrl')->assertHasNoErrors('privacyUrl')
        ->assertSee('Die Adresse für „Impressum“ muss mit https:// (oder http://) beginnen.');

    Livewire::test(BrandingPanel::class)->set('imprintUrl', 'https://example.org/impressum')->call('save')->assertHasNoErrors();
});

it('asks for the current password before a new one', function (): void {
    Livewire::test(AccountPanel::class)->set('password.current', 'falsch')->set('password.new', 'neues-passwort')->call('changePassword')
        ->assertHasErrors('password.current')->assertSee('Das bisherige Passwort stimmt nicht.');
    expect(auth()->validate(['name' => auth()->user()?->name, 'password' => 'neues-passwort']))->toBeFalse();

    Livewire::test(AccountPanel::class)->set('password.current', UserFactory::PASSWORD)->set('password.new', 'neues-passwort')->call('changePassword')
        ->assertHasNoErrors();
    expect(auth()->validate(['name' => auth()->user()?->name, 'password' => 'neues-passwort']))->toBeTrue();
});

it('keeps Laravel\'s English messages for an English instance', function (): void {
    app(InstanceSettings::class)->setLanguage(Language::English);
    app()->setLocale('en');
    $template = Template::create(['name' => 'Journal']);

    Livewire::test(TemplateGallery::class)->call('edit', $template->id)->set('name', '')->call('save')
        ->assertSee('The name field is required.')->assertDontSee('validation.');
});
