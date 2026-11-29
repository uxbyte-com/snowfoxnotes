<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Livewire\Settings\AccountPanel;
use App\Livewire\Settings\BrandingPanel;
use App\Livewire\SignIn;
use App\Models\User;
use App\Settings\InstanceSettings;
use App\Support\Format;
use App\Support\Locale;
use Database\Factories\UserFactory;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * Which language a page speaks: the account's choice, else the instance's,
 * else – on a fresh instance – the browser's, else German.
 */

it('greets a fresh instance in the language the browser asks for', function (string $header, string $lang): void {
    $this->get('/anmelden', ['Accept-Language' => $header])->assertOk()->assertSee('<html lang="'.$lang.'"', false);
})->with([
    'English' => ['en-GB,en;q=0.9', 'en'],
    'German' => ['de-AT,de;q=0.9,en;q=0.5', 'de'],
    'neither' => ['fr-FR,fr;q=0.9', 'de'],
    'nothing' => ['', 'de'],
]);

it('keeps the language the instance was set up in – for the sign-in page from then on', function (): void {
    app()->setLocale('en');
    $code = app(InstanceSettings::class)->inviteCode();
    Livewire::test(SignIn::class)->set('form.name', 'Dennis')->set('form.password', UserFactory::PASSWORD)->set('form.code', $code)->call('submit');

    expect(app(InstanceSettings::class)->language())->toBe(Language::English);
    auth()->logout();
    $this->get('/anmelden', ['Accept-Language' => 'de'])->assertSee('<html lang="en"', false);
});

it('speaks the language an account chose, whatever the instance and the browser say', function (): void {
    app(InstanceSettings::class)->setLanguage(Language::German);
    $user = User::factory()->create(['preferences' => ['language' => 'en']]);

    $this->actingAs($user)->get('/', ['Accept-Language' => 'de'])->assertSee('<html lang="en"', false);
    $this->actingAs(User::factory()->create())->get('/', ['Accept-Language' => 'en'])->assertSee('<html lang="de"', false);
});

it('lets everyone choose their language and admins the instance\'s', function (): void {
    $user = $this->signIn(User::factory()->create(['preferences' => ['theme' => 'dark']]));

    Livewire::test(AccountPanel::class)->call('setLanguage', 'en')->assertRedirect(route('settings', ['bereich' => 'account']));
    expect($user->fresh()->preferences)->toBe(['theme' => 'dark', 'language' => 'en']);

    Livewire::test(AccountPanel::class)->call('setLanguage', 'fr');
    expect($user->fresh()->preferences['language'])->toBe('en');

    Livewire::test(BrandingPanel::class)->call('setLanguage', 'en');
    expect(app(InstanceSettings::class)->language())->toBe(Language::English);
});

it('writes dates and numbers the way the language does', function (): void {
    $date = Carbon::parse('2026-08-24 13:09:00', 'UTC');

    Locale::apply(Language::German);
    expect(Format::fullDate($date))->toBe('24. August 2026, 15:09')
        ->and(Format::number(1240))->toBe('1.240')
        ->and(Format::bytes(1468006))->toBe('1,4 MB');

    Locale::apply(Language::English);
    expect(Format::fullDate($date))->toBe('August 24, 2026, 3:09 PM')
        ->and(Format::number(1240))->toBe('1,240')
        ->and(Format::bytes(1468006))->toBe('1.4 MB')
        ->and(Format::listDate(now()->subDay()))->toBe('Yesterday');
});
