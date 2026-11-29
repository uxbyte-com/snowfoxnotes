<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Livewire\SignIn;
use App\Models\AppSetting;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use App\Services\Accounts;
use App\Settings\InstanceSettings;
use App\Support\Locale;
use App\Support\SignInLimiter;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Submits the sign-in form – `register` switches to creating an account. */
function submitSignIn(string $name, string $password, string $code = '', bool $register = false): Testable
{
    $form = Livewire::test(SignIn::class);
    if ($register) {
        $form->set('mode', 'register');
    }

    return $form->set('form.name', $name)->set('form.password', $password)->set('form.code', $code)->call('submit');
}

it('asks an empty instance to be set up with its own invite code, left in a file on the server', function (): void {
    $this->get('/')->assertRedirect(route('login'));

    $page = Livewire::test(SignIn::class)->assertSee('storage/app/private/setup-code.txt');
    $code = app(InstanceSettings::class)->inviteCode();
    expect($code)->toMatch('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/')
        ->and(Storage::disk('local')->get('setup-code.txt'))->toContain($code);
    $page->assertDontSee($code);

    submitSignIn('Dennis', UserFactory::PASSWORD, 'FALSCH')->assertSet('error', 'Der Zugangscode stimmt nicht.');
    expect(User::count())->toBe(0);

    submitSignIn('Dennis', UserFactory::PASSWORD, strtolower($code))->assertRedirect(route('home'));

    $this->assertAuthenticated();
    // The first account gets a note to look at, and the file is gone.
    expect(Note::first())->title->toBe('Willkommen')->author->toBe('Dennis');
    Storage::disk('local')->assertMissing('setup-code.txt');
});

it('welcomes the first account in the language it was set up in', function (): void {
    Locale::apply(Language::English);

    app(Accounts::class)->create('Dennis', UserFactory::PASSWORD);

    $note = Note::with('labels')->firstOrFail();
    expect($note->title)->toBe('Welcome')
        ->and($note->markdown)->toContain('on your own server')
        ->and($note->tags())->toBe(['welcome'])
        ->and(Folder::orderBy('created_at')->pluck('name')->all())->toEqualCanonicalizing(['Personal', 'Ideas'])
        ->and(app(InstanceSettings::class)->language())->toBe(Language::English);
});

it('takes the first invite code from the .env when one is set there', function (): void {
    config(['notes.default_invite_code' => 'abcd-2345']);

    expect(app(InstanceSettings::class)->inviteCode())->toBe('ABCD-2345');
});

it('draws a different invite code on every instance', function (): void {
    $first = app(InstanceSettings::class)->inviteCode();
    AppSetting::query()->delete();
    app()->forgetInstance(InstanceSettings::class);

    expect(app(InstanceSettings::class)->inviteCode())->not->toBe($first);
});

it('refuses a wrong password', function (): void {
    User::factory()->create(['name' => 'Dennis']);

    submitSignIn('dennis', 'nicht-richtig')->assertSet('error', 'Name, E-Mail oder Passwort stimmt nicht.');
    $this->assertGuest();

    submitSignIn('dennis', UserFactory::PASSWORD)->assertRedirect(route('home'));
    $this->assertAuthenticated();
});

it('counts tries at an account once, by name or by address, from any address', function (): void {
    User::factory()->create(['name' => 'Dennis', 'email' => 'dennis@example.org']);

    foreach (range(1, 10) as $try) {
        SignInLimiter::for('10.0.0.'.$try, $try % 2 === 0 ? 'Dennis' : 'DENNIS@example.org')->hit();
    }

    expect(SignInLimiter::for('10.0.1.1', 'dennis')->blockedFor())->not->toBeNull()
        ->and(SignInLimiter::for('10.0.1.1', 'dennis@example.org')->blockedFor())->not->toBeNull()
        ->and(SignInLimiter::for('10.0.1.1', 'Mira')->blockedFor())->toBeNull();
});

it('registers further accounts only with the current code and a free name', function (string $name, string $password, string $error): void {
    User::factory()->create(['name' => 'Dennis']);

    submitSignIn($name, $password, app(InstanceSettings::class)->renewInviteCode(), register: true)->assertSet('error', $error);
    expect(User::count())->toBe(1);
})->with([
    'name taken (any case)' => ['DENNIS', UserFactory::PASSWORD, 'Diesen Namen gibt es hier schon.'],
    'password too short' => ['Mara', 'kurz', 'Das Passwort braucht mindestens 8 Zeichen.'],
]);

it('never takes a password on the command line, and turns down one that differs', function (): void {
    $user = User::factory()->create(['name' => 'Dennis']);
    $before = $user->password;

    expect(fn () => $this->artisan('notes:account:password', ['name' => 'Dennis', 'password' => 'in-der-history'])->run())->toThrow(InvalidArgumentException::class);

    $this->artisan('notes:account:password', ['name' => 'Dennis'])
        ->expectsQuestion('Neues Passwort', 'neues-passwort')
        ->expectsQuestion('Noch einmal zur Sicherheit', 'vertippt')
        ->expectsOutputToContain('nicht gleich')
        ->assertFailed();
    expect($user->fresh()?->password)->toBe($before);

    $this->artisan('notes:account:password', ['name' => 'Dennis', '--no-interaction' => true])
        ->expectsOutputToContain('nur in einem Terminal')
        ->assertFailed();
});

it('asks before an account goes from the console – unless told not to', function (): void {
    User::factory()->admin()->create(['name' => 'Dennis']);
    User::factory()->create(['name' => 'Mara']);
    User::factory()->create(['name' => 'Tom']);

    $this->artisan('notes:account:remove', ['name' => 'Mara'])
        ->expectsConfirmation('Konto „Mara“ entfernen? Seine Notizen bleiben.', 'no')
        ->assertSuccessful();
    expect(User::findByName('Mara'))->not->toBeNull();

    $this->artisan('notes:account:remove', ['name' => 'Mara'])
        ->expectsConfirmation('Konto „Mara“ entfernen? Seine Notizen bleiben.', 'yes')
        ->assertSuccessful();
    expect(User::findByName('Mara'))->toBeNull();

    $this->artisan('notes:account:remove', ['name' => 'Tom', '--no-interaction' => true])
        ->expectsOutputToContain('--force')
        ->assertFailed();
    expect(User::findByName('Tom'))->not->toBeNull();

    $this->artisan('notes:account:remove', ['name' => 'Tom', '--force' => true])->assertSuccessful();
    expect(User::findByName('Tom'))->toBeNull();
});

it('registers a further account with the current code', function (): void {
    User::factory()->create(['name' => 'Dennis']);

    submitSignIn('Mara', UserFactory::PASSWORD, app(InstanceSettings::class)->renewInviteCode(), register: true)->assertRedirect(route('home'));
    expect(User::count())->toBe(2);
});

it('manages accounts from the console', function (): void {
    User::factory()->create(['name' => 'Dennis']);

    $this->artisan('notes:account:password', ['name' => 'Dennis'])
        ->expectsQuestion('Neues Passwort', 'neues-passwort')
        ->expectsQuestion('Noch einmal zur Sicherheit', 'neues-passwort')
        ->assertSuccessful();
    expect(auth()->validate(['name' => 'Dennis', 'password' => 'neues-passwort']))->toBeTrue();

    $before = app(InstanceSettings::class)->inviteCode();
    $this->artisan('notes:invite-code', ['--renew' => true])->assertSuccessful();
    expect(app(InstanceSettings::class)->inviteCode())->not->toBe($before);
});
