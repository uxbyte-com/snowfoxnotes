<?php

declare(strict_types=1);

use App\Enums\MailSecurity;
use App\Exceptions\AccountRuleViolation;
use App\Livewire\ForgotPassword;
use App\Livewire\ResetPassword;
use App\Livewire\Settings\AccountPanel;
use App\Livewire\Settings\MailPanel;
use App\Livewire\SignIn;
use App\Mail\EmailConfirmation;
use App\Mail\PasswordResetLink;
use App\Mail\TestMail;
use App\Models\Note;
use App\Models\User;
use App\Services\Accounts;
use App\Services\EmailAddresses;
use App\Services\Mail\InstanceMailer;
use App\Settings\InstanceSettings;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/*
 * E-mail addresses (voluntary), "forgot password" and deleting one's own
 * account. Links for a new password only go to confirmed addresses; the
 * forgot-password page never tells whether an account exists.
 */

beforeEach(function (): void {
    Mail::fake();
    // The reset mail goes out after the answer (PasswordResets) – here right away.
    $this->withoutDefer();
    app(InstanceSettings::class)->setMail('smtp.example.org', 587, MailSecurity::StartTls, 'notizen@example.org', 'geheim', '', '');
});

/** An account whose address is confirmed. */
function withConfirmedEmail(string $name = 'Mira', string $email = 'mira@example.org'): User
{
    $user = User::factory()->writer()->create(['name' => $name]);
    $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();

    return $user;
}

/** The link in the last reset mail. */
function sentResetUrl(): string
{
    $url = '';
    Mail::assertSent(PasswordResetLink::class, function (PasswordResetLink $mail) use (&$url): bool {
        $url = $mail->url;

        return true;
    });

    return $url;
}

it('stores the address in lower case, asks to confirm it and confirms through the signed link', function (): void {
    $user = User::factory()->create(['name' => 'Dennis']);
    $this->actingAs($user);

    Livewire::test(AccountPanel::class)->set('email', '  Dennis@Example.ORG ')->call('saveEmail')->assertSet('problem', null);

    expect($user->refresh()->email)->toBe('dennis@example.org')->and($user->email_verified_at)->toBeNull();
    $link = '';
    Mail::assertSent(EmailConfirmation::class, function (EmailConfirmation $mail) use (&$link): bool {
        $link = $mail->url;

        return $mail->hasTo('dennis@example.org');
    });

    // A tampered link does nothing; the real one confirms – also signed out.
    $this->get(str_replace('signature=', 'signature=0', $link))->assertForbidden();
    auth()->logout();
    $this->get($link)->assertRedirect(route('login'));
    expect($user->refresh()->hasConfirmedEmail())->toBeTrue();

    // A changed address has to be confirmed again – the old link no longer fits it.
    app(EmailAddresses::class)->change($user, 'neu@example.org');
    expect($user->refresh()->hasConfirmedEmail())->toBeFalse();
    $this->get($link);
    expect($user->refresh()->hasConfirmedEmail())->toBeFalse();
});

it('refuses an address another account already has, in any spelling', function (): void {
    withConfirmedEmail();
    $this->actingAs(User::factory()->create());

    Livewire::test(AccountPanel::class)->set('email', 'MIRA@example.org')->call('saveEmail')
        ->assertSet('problem', 'Diese Adresse gehört hier schon zu einem anderen Konto.')
        ->assertSet('email', '');
    Livewire::test(AccountPanel::class)->set('email', 'keine-adresse')->call('saveEmail')
        ->assertSet('problem', 'Das sieht nicht nach einer E-Mail-Adresse aus.');
});

it('lets nobody keep an address by typing it first – an unconfirmed one passes to whoever confirms it', function (): void {
    $squatter = User::factory()->writer()->create(['name' => 'Ute']);
    $this->actingAs($squatter);
    Livewire::test(AccountPanel::class)->set('email', 'mira@example.org')->call('saveEmail')->assertSet('problem', null);

    $mira = User::factory()->writer()->create(['name' => 'Mira']);
    $this->actingAs($mira);
    Livewire::test(AccountPanel::class)->set('email', 'mira@example.org')->call('saveEmail')->assertSet('problem', null);

    expect($squatter->refresh()->email)->toBeNull()->and($mira->refresh()->email)->toBe('mira@example.org');
});

it('keeps names and addresses apart: no "@" in new names, no address that is a name', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Dennis']);
    $old = User::factory()->writer()->create(['name' => 'ute@example.org']);
    $accounts = app(Accounts::class);

    expect(fn () => $accounts->create('mira@example.org', 'lang-genug-1'))->toThrow(AccountRuleViolation::class, 'kein @')
        ->and(fn () => $accounts->rename($admin, 'dennis@example.org'))->toThrow(AccountRuleViolation::class, 'kein @');
    // An older name with an "@" stays as it is.
    $accounts->rename($old, 'Ute@example.org');
    expect($old->refresh()->name)->toBe('Ute@example.org');

    $this->actingAs($admin);
    Livewire::test(AccountPanel::class)->set('email', 'UTE@example.org')->call('saveEmail')
        ->assertSet('problem', 'Diese Adresse ist hier schon der Name eines Kontos.');
});

it('signs in with the name or the address', function (): void {
    withConfirmedEmail();

    Livewire::test(SignIn::class)->set('form.name', 'Mira@Example.org')->set('form.password', UserFactory::PASSWORD)->call('submit')
        ->assertRedirect(route('home'));
    $this->assertAuthenticated();
});

it('takes a voluntary address when creating an account', function (): void {
    User::factory()->create();
    $code = app(InstanceSettings::class)->inviteCode();

    Livewire::test(SignIn::class)->set('mode', 'register')
        ->set('form.name', 'Ute')->set('form.password', 'lang-genug-1')->set('form.code', $code)->set('form.email', 'ute@example.org')
        ->call('submit')->assertRedirect(route('home'));

    expect(User::findByName('Ute')?->email)->toBe('ute@example.org');
    Mail::assertSent(EmailConfirmation::class, fn (EmailConfirmation $mail): bool => $mail->hasTo('ute@example.org'));
});

it('does not create half an account when the address is taken', function (): void {
    withConfirmedEmail();
    $code = app(InstanceSettings::class)->inviteCode();

    Livewire::test(SignIn::class)->set('mode', 'register')
        ->set('form.name', 'Ute')->set('form.password', 'lang-genug-1')->set('form.code', $code)->set('form.email', 'mira@example.org')
        ->call('submit')->assertSet('error', 'Diese Adresse gehört hier schon zu einem anderen Konto.');

    expect(User::findByName('Ute'))->toBeNull();
});

it('sends a reset link only to a confirmed address and says the same either way', function (): void {
    withConfirmedEmail();
    User::factory()->create(['name' => 'Ohne'])->forceFill(['email' => 'ohne@example.org'])->save();

    foreach (['niemand', 'Ohne', 'ohne@example.org'] as $login) {
        Livewire::test(ForgotPassword::class)->set('login', $login)->call('submit')->assertSet('sent', true)->assertSee('Wenn zu diesem Namen');
    }
    Mail::assertNothingSent();

    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit')->assertSet('sent', true)->assertSee('Wenn zu diesem Namen');
    Mail::assertSent(PasswordResetLink::class, fn (PasswordResetLink $mail): bool => $mail->hasTo('mira@example.org'));
    // Only the hash is stored.
    expect(DB::table('password_reset_tokens')->value('token_hash'))->not->toContain(basename(sentResetUrl()));
});

it('sets a new password through the link once, signs out everywhere and keeps the link from working again', function (): void {
    $mira = withConfirmedEmail();
    DB::table('sessions')->insert(['id' => 'alt', 'user_id' => $mira->id, 'payload' => '', 'last_activity' => time()]);
    Livewire::test(ForgotPassword::class)->set('login', 'mira@example.org')->call('submit');
    $token = basename(sentResetUrl());

    $this->get(route('password.reset', $token))->assertOk()->assertSee('Mira');
    Livewire::test(ResetPassword::class, ['token' => $token])->set('password', 'kurz')->call('submit')
        ->assertSet('error', 'Das Passwort braucht mindestens 8 Zeichen.');
    Livewire::test(ResetPassword::class, ['token' => $token])->set('password', 'ganz-neu-1234')->call('submit')
        ->assertRedirect(route('login'));

    expect(Auth::getProvider()->validateCredentials($mira->refresh(), ['password' => 'ganz-neu-1234']))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $mira->id)->count())->toBe(0);
    Livewire::test(ResetPassword::class, ['token' => $token])->assertSee('Dieser Link gilt nicht mehr')
        ->set('password', 'noch-einmal-123')->call('submit')->assertSet('error', 'Dieser Link gilt nicht mehr. Fordere bitte einen neuen an.');
});

it('lets a reset link expire after an hour and fall away with a password change', function (): void {
    $mira = withConfirmedEmail();
    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');
    $token = basename(sentResetUrl());

    $this->travel(61)->minutes();
    Livewire::test(ResetPassword::class, ['token' => $token])->assertSee('Dieser Link gilt nicht mehr');

    $this->travel(1)->minutes();
    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');
    $token = basename(sentResetUrl());
    app(Accounts::class)->setPassword($mira, 'anders-gesetzt-1');
    Livewire::test(ResetPassword::class, ['token' => $token])->assertSee('Dieser Link gilt nicht mehr');
});

it('sends at most one reset link a minute per account', function (): void {
    withConfirmedEmail();

    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');
    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');
    Mail::assertSentCount(1);

    $this->travel(61)->seconds();
    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');
    Mail::assertSentCount(2);
});

it('offers no reset while the instance cannot send mail', function (): void {
    app(InstanceSettings::class)->forgetMail();
    withConfirmedEmail();

    expect(app(InstanceMailer::class)->available())->toBeFalse();
    Livewire::test(SignIn::class)->assertDontSee('Passwort vergessen?');
    Livewire::test(ForgotPassword::class)->assertSee('Diese Instanz verschickt keine E-Mails')
        ->set('login', 'mira')->call('submit');
    Mail::assertNothingSent();
});

it('deletes the own account after the password, keeps the notes and never the last admin', function (): void {
    $admin = User::factory()->admin()->create();
    $mira = withConfirmedEmail();
    Note::factory()->create(['title' => 'Bleibt', 'author' => 'Mira']);

    $this->actingAs($mira)->post(route('account.destroy'), ['password' => 'falsch'])
        ->assertRedirect(route('settings', ['bereich' => 'account']))->assertSessionHas('accountProblem');
    expect(User::find($mira->id))->not->toBeNull();

    $this->actingAs($mira)->post(route('account.destroy'), ['password' => UserFactory::PASSWORD])
        ->assertRedirect(route('login'))->assertSessionHas('status', 'Dein Konto ist gelöscht.');
    $this->assertGuest();
    expect(User::find($mira->id))->toBeNull()->and(Note::sole()->author)->toBe('Mira');

    $this->actingAs($admin)->post(route('account.destroy'), ['password' => UserFactory::PASSWORD])
        ->assertSessionHas('accountProblem', 'Das letzte Konto lässt sich nicht entfernen.');
    expect(User::find($admin->id))->not->toBeNull();
});

it('keeps the SMTP password secret, keeps it when the field stays empty and sends a test mail', function (): void {
    app(InstanceSettings::class)->forgetMail();
    $admin = User::factory()->admin()->create();
    $admin->forceFill(['email' => 'admin@example.org'])->save();
    $this->actingAs($admin);

    $panel = Livewire::test(MailPanel::class)
        ->set('host', 'smtp.example.org')->set('security', 'tls')->assertSet('port', 465)
        ->set('username', 'notizen@example.org')->set('password', 'smtp-geheim')
        ->call('save')->assertSet('problem', null)->assertSet('password', '');

    $settings = app(InstanceSettings::class);
    expect($settings->mail()?->password)->toBe('smtp-geheim')
        ->and(DB::table('app_settings')->where('key', 'mail_password')->value('value'))->not->toContain('smtp-geheim');
    Livewire::test(MailPanel::class)->assertSet('password', '')->assertDontSee('smtp-geheim')->call('save');
    expect(app(InstanceSettings::class)->mail()?->password)->toBe('smtp-geheim');

    $panel->set('testTo', 'admin@example.org')->call('sendTest')->assertSet('problem', null);
    expect(config('mail.mailers.snowfox'))->toMatchArray(['scheme' => 'smtps', 'host' => 'smtp.example.org', 'port' => 465, 'password' => 'smtp-geheim']);
    // Without a sender of its own, the user name sends.
    Mail::assertSent(TestMail::class, fn (TestMail $mail): bool => $mail->hasTo('admin@example.org') && ($mail->from[0]['address'] ?? null) === 'notizen@example.org');

    Livewire::test(MailPanel::class)->set('username', 'kein-absender')->set('fromAddress', '')->call('save')
        ->assertHasErrors('username')
        ->assertSee('Als Absender braucht es eine E-Mail-Adresse – als eigenes Feld oder als Benutzername.');
});

it('builds the links in mails from APP_URL, never from a host the request names', function (): void {
    config(['app.url' => 'https://notes.example.org']);
    withConfirmedEmail();

    $this->withHeaders(['X-Forwarded-Host' => 'evil.example'])->get(route('password.request'))->assertOk()->assertDontSee('evil.example');
    Livewire::test(ForgotPassword::class)->set('login', 'mira')->call('submit');

    expect(sentResetUrl())->toStartWith('https://notes.example.org/passwort-neu/')
        // Only for the mail – the rest of the request keeps its own address.
        ->and(url('/'))->not->toStartWith('https://notes.example.org');
});

it('says in the mail settings when APP_URL is missing – and what to enter', function (): void {
    $this->signIn();
    config(['app.url' => 'http://localhost']);
    Livewire::test(MailPanel::class)->assertSee('fehlt')->assertSeeHtml('<code>APP_URL=http://localhost</code>');

    config(['app.url' => 'https://notizen.example.org']);
    Livewire::test(MailPanel::class)->assertDontSeeHtml('<code>APP_URL=');
});
