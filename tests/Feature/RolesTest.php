<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Enums\InviteRole;
use App\Enums\Role;
use App\Enums\SettingsCategory;
use App\Livewire\Assistant;
use App\Livewire\Authorization\LivewireAccessControl;
use App\Livewire\FolderSharingDialog;
use App\Livewire\ForgotPassword;
use App\Livewire\Help;
use App\Livewire\NoteEditor;
use App\Livewire\NoteList;
use App\Livewire\ResetPassword;
use App\Livewire\Settings;
use App\Livewire\Settings\AccountPanel;
use App\Livewire\Settings\AssistantPanel;
use App\Livewire\Settings\BackupPanel;
use App\Livewire\Settings\BrandingPanel;
use App\Livewire\Settings\ConnectionsPanel;
use App\Livewire\Settings\DataPanel;
use App\Livewire\Settings\InvitePanel;
use App\Livewire\Settings\MailPanel;
use App\Livewire\Settings\McpPanel;
use App\Livewire\Settings\MembersPanel;
use App\Livewire\Settings\SystemPanel;
use App\Livewire\ShareTarget;
use App\Livewire\Sidebar;
use App\Livewire\SignIn;
use App\Livewire\Workspace;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use App\Services\Assistant\SystemPrompt;
use App\Services\Assistant\ToolRegistry;
use App\Services\Notes\Notes;
use App\Settings\InstanceSettings;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Roles: admins may do everything, users everything but administration,
 * readers only read. The server decides – the interface only hides.
 */

/** @return list<string> */
function visibleSections(User $user): array
{
    return array_map(fn (SettingsCategory $category): string => $category->value, SettingsCategory::visibleTo($user));
}

it('lets an admin create accounts, change roles and edit them', function (): void {
    $admin = $this->signIn(User::factory()->admin()->create(['name' => 'Admin']));
    Livewire::test(Settings::class)->call('show', 'members')->assertSet('category', 'members');
    $members = Livewire::test(MembersPanel::class);

    $members->set('newAccount.name', 'Mara')->set('newAccount.password', UserFactory::PASSWORD)->set('newAccount.role', 'reader')
        ->call('createAccount')->assertSet('problem', null)->assertSee('Mara');
    $mara = User::findByName('Mara');
    expect($mara->role)->toBe(Role::Reader);

    $members->call('setRole', $mara->id, 'user');
    expect($mara->fresh()->role)->toBe(Role::User);

    DB::table('sessions')->insert(['id' => 'old', 'user_id' => $mara->id, 'payload' => '', 'last_activity' => time()]);
    $members->call('editAccount', $mara->id)->set('edit.name', 'Mara K.')->set('edit.password', 'anderes-passwort')->call('saveAccount');
    expect($mara->fresh()->name)->toBe('Mara K.')
        ->and(auth()->validate(['name' => 'Mara K.', 'password' => 'anderes-passwort']))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $mara->id)->count())->toBe(0);

    // The last admin stays an admin.
    $members->call('setRole', $admin->id, 'reader')->assertSet('problem', 'Es muss mindestens einen Admin geben.');
    expect($admin->fresh()->role)->toBe(Role::Admin);

    $members->call('removeAccount', $mara->id);
    expect(User::find($mara->id))->toBeNull();
});

it('keeps administration away from users', function (): void {
    $user = $this->signIn(User::factory()->writer()->create(['name' => 'User']));
    $other = User::factory()->reader()->create(['name' => 'Mara']);

    Livewire::test(Settings::class)->call('show', 'members')->assertSet('category', 'account')->assertDontSee('Mitglieder');
    expect(visibleSections($user))->toBe(['account', 'appearance', 'reading', 'accessibility', 'workflow', 'device', 'data', 'backup']);

    Livewire::test(MembersPanel::class)->call('setRole', $other->id, 'admin')->assertForbidden();
    expect($other->fresh()->role)->toBe(Role::Reader);
    Livewire::test(AssistantPanel::class)->set('openaiKey', 'sk-x')->assertForbidden();
    Livewire::test(DataPanel::class)->call('setTrashDays', 7)->assertForbidden();
    Livewire::test(SystemPanel::class)->call('applyUpdate')->assertForbidden();
    // Their own account they may look after.
    Livewire::test(AccountPanel::class)->set('name', 'Ute')->call('saveName')->assertSet('problem', null);

    // Writing in the collection works.
    Livewire::test(Sidebar::class)->call('addFolder');
    expect(Folder::count())->toBe(1);
    $this->postJson(route('files.begin'), ['kind' => 'update', 'name' => 'x.zip', 'size' => 10])->assertForbidden();
    $this->get(route('backup'))->assertOk();
});

it('lets readers read but write nowhere', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $reader = $this->signIn(User::factory()->reader()->create(['name' => 'Reader']));

    // Reading, searching, opening works.
    Livewire::test(Workspace::class)->call('openNote', $note->id)->assertSet('note', $note->id);
    Livewire::test(NoteList::class)->set('search', 'Plan')->assertSee('Plan');
    Livewire::test(NoteEditor::class, ['note' => $note->id])->call('openVersions')->assertSet('dialog', 'versions')
        ->assertDontSee('Diesen Stand zurückholen');

    // Writing does not – neither by method, property nor event.
    Livewire::test(NoteEditor::class, ['note' => $note->id])->call('saveContent', 'Überschrieben', 1)->assertForbidden();
    Livewire::test(NoteEditor::class, ['note' => $note->id])->set('title', 'Neu')->assertForbidden();
    Livewire::test(NoteList::class)->call('trash', $note->id)->assertForbidden();
    Livewire::test(Sidebar::class)->call('addFolder')->assertForbidden();
    Livewire::test(Workspace::class)->dispatch('create-note')->assertForbidden();
    expect($note->fresh()->markdown)->toBe('Text')
        ->and(Note::count())->toBe(1)
        ->and(Folder::count())->toBe(0);

    // HTTP: uploading, syncing, the whole backup – locked.
    $this->postJson(route('files.begin'), ['kind' => 'attachment', 'name' => 'a.txt', 'size' => 3])->assertForbidden();
    $this->postJson(route('offline.sync'), ['changes' => []])->assertForbidden();
    $this->get(route('backup'))->assertForbidden();
    $this->get(route('export.markdown', $note->id))->assertOk();
    $this->postJson(route('offline.package'), ['all' => true])->assertOk();

    // Settings: the personal ones and data – and the AI-Assistant's phone setting, once it is on and AI is allowed.
    expect(visibleSections($reader))->toBe(['account', 'appearance', 'reading', 'accessibility', 'workflow', 'device', 'data']);
    app(InstanceSettings::class)->setSecret(AiProvider::Mistral, 'key');
    app(InstanceSettings::class)->setChatProvider(AiProvider::Mistral);
    expect(visibleSections($reader))->toBe(['account', 'appearance', 'reading', 'accessibility', 'workflow', 'device', 'ai', 'data'])
        ->and(visibleSections(User::factory()->reader()->withoutAi()->create()))->toBe(['account', 'appearance', 'reading', 'accessibility', 'workflow', 'device', 'data']);
    Livewire::test(BackupPanel::class)->call('importMarkdown', [])->assertForbidden();

    // The workspace without the buttons for creating.
    $this->get('/')->assertOk()->assertSee('data-role="reader"', false)->assertDontSee('aria-label="Neu anlegen"', false);
});

it('gives the assistant only reading tools for readers', function (): void {
    $names = fn (bool $mayWrite): array => array_column(app(ToolRegistry::class)->definitions($mayWrite), 'name');

    expect($names(true))->toContain('updateNote')
        ->and($names(false))->not->toContain('updateNote')
        ->and($names(false))->toContain('readPdf')
        ->and(app(ToolRegistry::class)->evaluate('createNote', '{"title":"x"}', false))->toContain('darf nur lesen')
        ->and(app(SystemPrompt::class)->build(null, null, false))->toContain('darf nur lesen');
});

it('registers with the invite code according to the setting', function (): void {
    User::factory()->create(['name' => 'Dennis']);
    $code = app(InstanceSettings::class)->inviteCode();
    $register = fn (string $name) => Livewire::test(SignIn::class)->set('mode', 'register')
        ->set('form.name', $name)->set('form.password', UserFactory::PASSWORD)->set('form.code', $code)->call('submit');

    // Default: reader.
    $register('Mara')->assertRedirect(route('home'));
    expect(User::findByName('Mara')->role)->toBe(Role::Reader);
    auth()->logout();

    app(InstanceSettings::class)->setInviteRole(InviteRole::Off);
    $register('Tom')->assertSet('error', 'Neue Konten legt hier nur ein Admin an.');
    expect(User::findByName('Tom'))->toBeNull();
});

it('makes the first account an admin and sets roles from the console', function (): void {
    Livewire::test(SignIn::class)
        ->set('form.name', 'Dennis')->set('form.password', UserFactory::PASSWORD)->set('form.code', app(InstanceSettings::class)->inviteCode())
        ->call('submit');
    expect(User::findByName('Dennis')->role)->toBe(Role::Admin);

    $this->artisan('notes:account:create', ['name' => 'Mara', '--role' => 'reader'])
        ->expectsQuestion('Passwort für das Konto', UserFactory::PASSWORD)
        ->expectsQuestion('Noch einmal zur Sicherheit', UserFactory::PASSWORD)
        ->assertSuccessful();
    expect(User::findByName('Mara')->role)->toBe(Role::Reader);
    $this->artisan('notes:account:role', ['name' => 'Mara', 'role' => 'admin'])->assertSuccessful();
    expect(User::findByName('Mara')->role)->toBe(Role::Admin);
    $this->artisan('notes:account:role', ['name' => 'Mara', 'role' => 'chef'])->assertFailed();

    // What is missing is asked for.
    $this->artisan('notes:account:role')
        ->expectsQuestion('Welches Konto?', 'Mara')
        ->expectsQuestion('Welche Rolle?', 'reader')
        ->assertSuccessful();
    expect(User::findByName('Mara')->role)->toBe(Role::Reader);
});

it('allows the AI per account', function (): void {
    $this->signIn(User::factory()->admin()->create(['name' => 'Admin']));
    $uwe = User::factory()->writer()->create(['name' => 'Uwe']);
    expect($uwe->mayUseAi())->toBeTrue();

    Livewire::test(MembersPanel::class)->assertSee('Darf KI nutzen')->call('setAi', $uwe->id, false);
    expect($uwe->fresh()->mayUseAi())->toBeFalse()
        // Admins always may – even without the tick.
        ->and(User::factory()->admin()->withoutAi()->create(['name' => 'Ada'])->mayUseAi())->toBeTrue();

    $note = app(Notes::class)->create(null, 'Plan', 'Text');
    $this->signIn($uwe->fresh());
    $this->postJson(route('assistant.chat'), ['message' => 'Hallo'])->assertForbidden();
    $this->postJson(route('assistant.quick'), ['messages' => [['role' => 'user', 'content' => 'x']]])->assertForbidden();
    $this->post(route('assistant.transcribe'))->assertForbidden();
    Livewire::test(NoteEditor::class, ['note' => $note->id])->call('assistSuggest', 'title')->assertForbidden();
    Livewire::test(Assistant::class)->assertDontSee('Assistent öffnen');
    $this->get('/')->assertSee('data-ai="0"', false);
    // Writing still works.
    Livewire::test(NoteEditor::class, ['note' => $note->id])->call('saveContent', 'Neu', $note->revision);
    expect($note->fresh()->markdown)->toBe('Neu');
});

it('creates accounts with or without AI, and self-registered ones without', function (): void {
    $this->signIn(User::factory()->admin()->create(['name' => 'Admin']));
    Livewire::test(MembersPanel::class)->set('newAccount.name', 'Kim')->set('newAccount.password', UserFactory::PASSWORD)
        ->set('newAccount.mayUseAi', false)->call('createAccount');
    expect(User::findByName('Kim')->mayUseAi())->toBeFalse();

    auth()->logout();
    Livewire::test(SignIn::class)->set('mode', 'register')
        ->set('form.name', 'Mara')->set('form.password', UserFactory::PASSWORD)->set('form.code', app(InstanceSettings::class)->inviteCode())->call('submit');
    expect(User::findByName('Mara')->mayUseAi())->toBeFalse();
});

/**
 * What a role may reach in one Livewire component: its own public methods and
 * properties the access control lets through.
 *
 * @param  class-string<Livewire\Component>  $class
 * @return array{methods: list<string>, properties: list<string>}
 */
function reachableFor(User $user, string $class): array
{
    $component = new $class;
    $reflection = new ReflectionClass($class);
    $own = fn (ReflectionMethod|ReflectionProperty $member): bool => $member->getDeclaringClass()->getName() === $class;
    $lifecycle = ['mount', 'render', 'rendering', 'boot', 'booted', 'hydrate', 'dehydrate'];

    return [
        'methods' => array_values(array_map(
            fn (ReflectionMethod $method): string => $method->getName(),
            array_filter($reflection->getMethods(ReflectionMethod::IS_PUBLIC), fn (ReflectionMethod $method): bool => $own($method)
                && ! $method->isStatic()
                && ! in_array($method->getName(), $lifecycle, true)
                && LivewireAccessControl::allowsCall($user, $component, $method->getName())),
        )),
        'properties' => array_values(array_map(
            fn (ReflectionProperty $property): string => $property->getName(),
            array_filter($reflection->getProperties(ReflectionProperty::IS_PUBLIC), fn (ReflectionProperty $property): bool => $own($property)
                && LivewireAccessControl::allowsUpdate($user, $component, $property->getName())),
        )),
    ];
}

// Deny by default: a new method or property is closed to readers until it is
// opened on purpose – and then it has to be added here as well.
it('opens exactly these methods and properties to readers', function (string $class, array $methods, array $properties): void {
    $reader = User::factory()->reader()->make();

    $reachable = reachableFor($reader, $class);

    expect($reachable['methods'])->toEqualCanonicalizing($methods)
        ->and($reachable['properties'])->toEqualCanonicalizing($properties);
})->with([
    'workspace' => [Workspace::class, ['selectView', 'openNote', 'noteRemoved', 'treeChanged'], ['view', 'note']],
    'sidebar' => [Sidebar::class, ['refresh', 'select', 'toggle', 'expand', 'folderNoteCount'], ['view']],
    'note list' => [NoteList::class, ['refresh', 'open', 'setSort', 'openMention', 'markSeen', 'markAllSeen', 'removeMention', 'labelNames', 'showCalendar', 'leaf', 'showToday', 'showDay', 'searchFor'], ['view', 'note', 'search', 'everywhere', 'shown']],
    'note editor' => [NoteEditor::class, ['remoteRevision', 'reload', 'openVersions', 'closeDialog', 'pdfTextChanged', 'linkTargets', 'assistantChanged', 'changedElsewhere', 'searchKeyword'], ['note']],
    'assistant' => [Assistant::class, [], []],
    'settings' => [Settings::class, ['show'], ['category']],
    'help' => [Help::class, [], []],
    'own account' => [AccountPanel::class, ['saveName', 'saveEmail', 'resendConfirmation', 'changePassword', 'startTwoFactor', 'confirmTwoFactor', 'cancelTwoFactor', 'renewRecoveryCodes', 'disableTwoFactor', 'dismissRecoveryCodes', 'setLanguage'], ['name', 'email', 'password', 'settingUpTwoFactor', 'twoFactorCode', 'twoFactorPassword', 'message', 'problem']],
    'assistant settings' => [AssistantPanel::class, [], []],
    'backup' => [BackupPanel::class, [], []],
    'data' => [DataPanel::class, [], []],
    'members' => [MembersPanel::class, [], []],
    'invites' => [InvitePanel::class, [], []],
    'mail' => [MailPanel::class, [], []],
    'branding' => [BrandingPanel::class, [], []],
    'share' => [ShareTarget::class, [], []],
    'folder sharing' => [FolderSharingDialog::class, [], []],
    'mcp' => [McpPanel::class, [], []],
    'connections' => [ConnectionsPanel::class, ['create', 'revoke', 'dismissIssued'], ['newName', 'newCanWrite', 'message', 'problem']],
    'system' => [SystemPanel::class, [], []],
    'sign-in' => [SignIn::class, ['toggleMode', 'submit', 'submitCode', 'cancelCode'], ['mode', 'form', 'error', 'code']],
    'forgot password' => [ForgotPassword::class, ['submit'], ['login', 'sent', 'error']],
    'new password' => [ResetPassword::class, ['submit'], ['token', 'password', 'error']],
]);

it('keeps administration closed to users – they reach no more than readers there', function (string $class): void {
    $user = User::factory()->writer()->make();
    $reader = User::factory()->reader()->make();

    expect(reachableFor($user, $class))->toBe(reachableFor($reader, $class));
})->with([AssistantPanel::class, DataPanel::class, MembersPanel::class, InvitePanel::class, McpPanel::class, SystemPanel::class]);
