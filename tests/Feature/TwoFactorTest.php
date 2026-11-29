<?php

declare(strict_types=1);

use App\Livewire\Settings\AccountPanel;
use App\Livewire\Settings\MembersPanel;
use App\Livewire\SignIn;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Totp;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Two-factor sign-in: after the password, a code from an authenticator app –
 * or a recovery code. Every code works once; an admin or the console gets a
 * person back in who lost the phone.
 */

/** The code the app shows right now – or the next one, which is still within the window. */
function appCode(User $user, int $offset = 0): string
{
    return Totp::code((string) $user->refresh()->two_factor_secret, Totp::step(time()) + $offset);
}

/** An account with two-factor on, and its recovery codes. */
function withTwoFactor(string $name = 'Mira'): array
{
    $user = User::factory()->writer()->create(['name' => $name]);
    $twoFactor = app(TwoFactor::class);
    $twoFactor->begin($user);
    // One step back, so the current code is still unused for the sign-in.
    $codes = $twoFactor->confirm($user, appCode($user, -1));

    return [$user->refresh(), $codes];
}

function signInWithPassword(string $name): Testable
{
    return Livewire::test(SignIn::class)->set('form.name', $name)->set('form.password', UserFactory::PASSWORD)->call('submit');
}

it('switches on only after the first code from the app and hands out ten recovery codes once', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $panel = Livewire::test(AccountPanel::class)->call('startTwoFactor')->assertSet('settingUpTwoFactor', true)->assertSee('<svg', false);
    expect($user->refresh()->hasTwoFactor())->toBeFalse()
        ->and(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))->not->toBe($user->two_factor_secret);

    $panel->set('twoFactorCode', '000000')->call('confirmTwoFactor')->assertSet('problem', fn (?string $problem): bool => str_starts_with((string) $problem, 'Der Code passt nicht'));
    $panel->set('twoFactorCode', appCode($user))->call('confirmTwoFactor')->assertSet('problem', null)->assertSee('Deine Wiederherstellungscodes');

    expect($user->refresh()->hasTwoFactor())->toBeTrue()
        ->and(app(TwoFactor::class)->recoveryCodesLeft($user))->toBe(10);
    // Shown once only – the next round trip no longer has them.
    $panel->call('dismissRecoveryCodes')->assertDontSee('Deine Wiederherstellungscodes');
});

it('asks for the code after the right password and signs in only with it', function (): void {
    [$mira] = withTwoFactor();

    $form = signInWithPassword('mira')->assertSet('mode', 'code')->assertNoRedirect();
    $this->assertGuest();

    $form->set('code', '000000')->call('submitCode')->assertSet('error', 'Der Code stimmt nicht.');
    $this->assertGuest();
    $form->set('code', appCode($mira))->call('submitCode')->assertRedirect(route('home'));
    $this->assertAuthenticatedAs($mira);
});

it('takes every code only once – the app code and each recovery code', function (): void {
    [$mira, $codes] = withTwoFactor();
    $code = appCode($mira);

    signInWithPassword('Mira')->set('code', $code)->call('submitCode')->assertRedirect(route('home'));
    auth()->logout();
    signInWithPassword('Mira')->set('code', $code)->call('submitCode')->assertSet('error', 'Der Code stimmt nicht.');

    signInWithPassword('Mira')->set('code', strtoupper(str_replace('-', ' ', $codes[0])))->call('submitCode')->assertRedirect(route('home'));
    auth()->logout();
    signInWithPassword('Mira')->set('code', $codes[0])->call('submitCode')->assertSet('error', 'Der Code stimmt nicht.');
    expect(app(TwoFactor::class)->recoveryCodesLeft($mira->refresh()))->toBe(9);
});

it('lets two sign-ins at the same moment take a code only once', function (): void {
    [$mira, $codes] = withTwoFactor();
    $code = appCode($mira);
    // Both requests read the account before either wrote.
    [$first, $second] = [User::findOrFail($mira->id), User::findOrFail($mira->id)];

    expect(app(TwoFactor::class)->verify($first, $code))->toBeTrue()
        ->and(app(TwoFactor::class)->verify($second, $code))->toBeFalse();

    [$first, $second] = [User::findOrFail($mira->id), User::findOrFail($mira->id)];
    expect(app(TwoFactor::class)->verify($first, $codes[1]))->toBeTrue()
        ->and(app(TwoFactor::class)->verify($second, $codes[1]))->toBeFalse()
        ->and(app(TwoFactor::class)->recoveryCodesLeft($mira->refresh()))->toBe(9);
});

it('never takes the code without the password before it, and only for five minutes', function (): void {
    [$mira] = withTwoFactor();

    // Straight to the second step: nothing waits in the session.
    Livewire::test(SignIn::class)->set('mode', 'code')->set('code', appCode($mira))->call('submitCode')
        ->assertSet('mode', 'login')->assertSet('error', 'Das hat zu lange gedauert. Bitte melde dich noch einmal an.');
    $this->assertGuest();

    $form = signInWithPassword('Mira');
    $this->travel(6)->minutes();
    $form->set('code', appCode($mira))->call('submitCode')->assertSet('mode', 'login');
    $this->assertGuest();
});

it('pauses after five wrong codes', function (): void {
    [$mira] = withTwoFactor();
    $form = signInWithPassword('Mira');

    foreach (range(1, 5) as $attempt) {
        $form->set('code', '00000'.$attempt)->call('submitCode');
    }
    $form->set('code', appCode($mira))->call('submitCode')
        ->assertSet('error', fn (?string $error): bool => str_starts_with((string) $error, 'Zu viele falsche Codes'));
    $this->assertGuest();
});

it('switches off and renews codes only with the password', function (): void {
    [$mira, $codes] = withTwoFactor();
    $this->actingAs($mira);

    Livewire::test(AccountPanel::class)->set('twoFactorPassword', 'falsch')->call('renewRecoveryCodes')->assertSet('problem', 'Das Passwort stimmt nicht.');
    Livewire::test(AccountPanel::class)->set('twoFactorPassword', UserFactory::PASSWORD)->call('renewRecoveryCodes')->assertSee('Deine Wiederherstellungscodes');
    expect(app(TwoFactor::class)->verify($mira->refresh(), $codes[1]))->toBeFalse();

    Livewire::test(AccountPanel::class)->set('twoFactorPassword', 'falsch')->call('disableTwoFactor');
    expect($mira->refresh()->hasTwoFactor())->toBeTrue();
    Livewire::test(AccountPanel::class)->set('twoFactorPassword', UserFactory::PASSWORD)->call('disableTwoFactor')->assertSet('problem', null);
    expect($mira->refresh()->hasTwoFactor())->toBeFalse()->and($mira->two_factor_secret)->toBeNull();
});

it('lets an admin and the console get someone back in who lost the phone', function (): void {
    [$mira] = withTwoFactor();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(MembersPanel::class)->call('resetTwoFactor', $mira->id)->assertSet('problem', null);
    expect($mira->refresh()->hasTwoFactor())->toBeFalse();

    [$ute] = withTwoFactor('Ute');
    $this->artisan('notes:account:2fa-off', ['name' => 'ute'])->assertSuccessful();
    expect($ute->refresh()->hasTwoFactor())->toBeFalse();
});

it('signs out other devices when two-factor is switched on', function (): void {
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'alt', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($user);

    Livewire::test(AccountPanel::class)->call('startTwoFactor')->set('twoFactorCode', appCode($user))->call('confirmTwoFactor');

    expect(DB::table('sessions')->where('id', 'alt')->exists())->toBeFalse();
    $this->assertAuthenticatedAs($user);
});
