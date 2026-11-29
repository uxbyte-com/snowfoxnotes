<?php

declare(strict_types=1);

use App\Enums\SettingsCategory;
use App\Livewire\Settings\ConnectionsPanel;
use App\Livewire\Settings\McpPanel;
use App\Models\AccessToken;
use App\Models\Mention;
use App\Models\Note;
use App\Models\Template;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Mcp\AccessTokens;
use App\Services\Notes\Folders;
use App\Services\Notes\Mentions;
use App\Services\Notes\Notes;
use App\Settings\InstanceSettings;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
 * MCP: AI apps connect with an access key and work as the key's account.
 * Off until an admin switches it on; reading by default, writing only when
 * both the key and the account allow it.
 */

/** @param  array<string, mixed>  $params */
function mcp(string $token, string $method, array $params = [], int|string|null $id = 1): TestResponse
{
    $message = ['jsonrpc' => '2.0', 'method' => $method, 'params' => (object) $params];
    if ($id !== null) {
        $message['id'] = $id;
    }

    return test()->postJson('/mcp', $message, ['Authorization' => 'Bearer '.$token]);
}

/** @return list<string> */
function toolNames(TestResponse $response): array
{
    return array_column($response->json('result.tools'), 'name');
}

/** @return array{0: AccessToken, 1: string} */
function issueKey(User $user, bool $canWrite = false): array
{
    return app(AccessTokens::class)->issue($user, 'Claude', $canWrite);
}

beforeEach(function (): void {
    app(InstanceSettings::class)->setMcpEnabled(true);
});

it('stays closed while switched off and without a valid key', function (): void {
    [, $key] = issueKey(User::factory()->admin()->create());

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized()->assertHeader('WWW-Authenticate');
    mcp('sfn_falsch', 'ping')->assertUnauthorized();
    mcp($key, 'ping')->assertOk()->assertJsonPath('result', []);

    app(InstanceSettings::class)->setMcpEnabled(false);
    mcp($key, 'ping')->assertForbidden();
});

it('lets AI apps make notes from templates, read the inbox and write blocks to reveal', function (): void {
    $user = User::factory()->writer()->create(['name' => 'Mara']);
    $lea = User::factory()->writer()->create(['name' => 'Lea']);
    [, $key] = issueKey($user, canWrite: true);
    $text = fn (string $tool, array $arguments = []): string => (string) mcp($key, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments])
        ->assertOk()->json('result.content.0.text');
    $template = Template::create(['name' => 'Protokoll', 'category' => 'Arbeit', 'title' => 'Protokoll {{datum}}', 'markdown' => "## Beschlüsse\n\n- ", 'tags' => ['meeting']]);

    expect($text('listTemplates'))->toContain('Protokoll (id: '.$template->id.') – eine Notiz · Arbeit')
        ->and($text('useTemplate', ['templateId' => 'tp_gibtsnicht']))->toContain('listTemplates')
        ->and($text('useTemplate', ['templateId' => $template->id, 'date' => '2026-11-12']))->toContain('id der Notiz');
    $made = Note::where('title', 'like', 'Protokoll %')->sole();
    expect($made->date)->toBe('2026-11-12')
        ->and($made->title)->not->toContain('{{')
        ->and($made->tags())->toBe(['meeting']);

    // What the inbox says gives no answer away, and reading it marks nothing as seen.
    $cards = app(Notes::class)->create(null, 'Vokabeln', "> [!spoiler]- Wo ist der Bahnhof?\n> ¿Dónde está la estación?");
    app(Mentions::class)->call($cards, $lea->id, $user->id);
    expect($text('listInbox'))->toContain('[neu] „Vokabeln“ (id: '.$cards->id.') von Lea')
        ->toContain('Wo ist der Bahnhof?')
        ->not->toContain('estación')
        ->and(Mention::sole()->seen_at)->toBeNull()
        ->and(mcp($key, 'initialize')->json('result.instructions'))->toContain('> [!spoiler]- Frage');
});

it('introduces itself and answers notifications without content', function (): void {
    [, $key] = issueKey(User::factory()->admin()->create());

    mcp($key, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-06-18')
        ->assertJsonPath('result.serverInfo.name', 'snowfox-notes')
        ->assertJsonPath('result.capabilities.tools.listChanged', false);
    mcp($key, 'initialize', ['protocolVersion' => '1999-01-01'])->assertJsonPath('result.protocolVersion', '2025-11-25');

    mcp($key, 'notifications/initialized', id: null)->assertStatus(202);
    // An answer from the app to a question of ours takes no answer either.
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'result' => (object) []], ['Authorization' => 'Bearer '.$key])->assertStatus(202);
    mcp($key, 'resources/list')->assertJsonPath('error.code', -32601);
    $this->get('/mcp')->assertStatus(405);
});

it('offers changing tools only to keys that may write', function (): void {
    $writer = User::factory()->writer()->create();
    [, $readKey] = issueKey($writer);
    [, $writeKey] = issueKey($writer, canWrite: true);
    [, $readerKey] = issueKey(User::factory()->reader()->create(), canWrite: true);

    expect(toolNames(mcp($readKey, 'tools/list')))->toContain('searchNotes', 'readNote')->not->toContain('createNote', 'trashNote')
        ->and(toolNames(mcp($writeKey, 'tools/list')))->toContain('createNote', 'trashNote')
        // A reader's key never writes, whatever was asked for.
        ->and(toolNames(mcp($readerKey, 'tools/list')))->not->toContain('createNote');

    $tool = collect(mcp($writeKey, 'tools/list')->json('result.tools'))->firstWhere('name', 'trashNote');
    expect($tool['annotations'])->toMatchArray(['readOnlyHint' => false, 'destructiveHint' => true])
        ->and($tool['inputSchema']['type'])->toBe('object');

    mcp($readKey, 'tools/call', ['name' => 'createNote', 'arguments' => ['title' => 'Nein']])
        ->assertJsonPath('result.isError', true);
    expect(Note::where('title', 'Nein')->exists())->toBeFalse();
});

it('reads and writes notes as the key\'s account', function (): void {
    $user = User::factory()->writer()->create(['name' => 'Mara']);
    [, $key] = issueKey($user, canWrite: true);
    $folder = app(Folders::class)->create(null, 'Arbeit');
    app(Notes::class)->create($folder->id, 'Einkauf', 'Milch und Brot');

    $found = mcp($key, 'tools/call', ['name' => 'searchNotes', 'arguments' => ['query' => 'Milch']])->assertOk();
    expect($found->json('result.isError'))->toBeFalse()
        ->and($found->json('result.content.0.text'))->toContain('Einkauf');

    mcp($key, 'tools/call', ['name' => 'createNote', 'arguments' => ['title' => 'Aus Claude', 'markdown' => 'Hallo', 'folderId' => $folder->id]])
        ->assertJsonPath('result.isError', false);
    $note = Note::where('title', 'Aus Claude')->firstOrFail();
    expect($note->folder_id)->toBe($folder->id)
        ->and($note->author)->toBe('Mara');

    mcp($key, 'tools/call', ['name' => 'gibtsNicht'])->assertJsonPath('error.code', -32602);
});

it('lets keys go with their account and keeps only a hash', function (): void {
    $user = User::factory()->writer()->create();
    User::factory()->admin()->create();
    [$token, $key] = issueKey($user);

    expect($token->hash)->not->toContain($key)->and($token->hint)->toBe(substr($key, -4));
    mcp($key, 'ping')->assertOk();
    expect($token->fresh()->last_used_at)->not->toBeNull();

    app(Accounts::class)->remove($user);
    expect(AccessToken::count())->toBe(0);
    mcp($key, 'ping')->assertUnauthorized();
});

it('lets everyone manage their own keys once an admin switched MCP on', function (): void {
    $admin = User::factory()->admin()->create();
    $reader = User::factory()->reader()->create();
    app(InstanceSettings::class)->setMcpEnabled(false);

    $this->signIn($reader);
    expect(SettingsCategory::Connections->isVisibleTo($reader))->toBeFalse();
    Livewire::test(McpPanel::class)->call('setEnabled', true)->assertForbidden();

    $this->signIn($admin);
    Livewire::test(McpPanel::class)->call('setEnabled', true);
    expect(app(InstanceSettings::class)->mcpEnabled())->toBeTrue()
        ->and(SettingsCategory::Connections->isVisibleTo($reader))->toBeTrue();
    [$adminToken] = issueKey($admin);

    $this->signIn($reader);
    $panel = Livewire::test(ConnectionsPanel::class)->set('newName', 'Claude')->set('newCanWrite', true)->call('create');
    $issued = $panel->viewData('issued');
    expect($issued)->toStartWith('sfn_');
    $token = $reader->accessTokens()->sole();
    // A reader asked for writing – the key still only reads.
    expect($token->can_write)->toBeFalse();
    mcp($issued, 'ping')->assertOk();

    // Someone else's key is out of reach; one's own goes.
    $panel->call('revoke', $adminToken->id);
    expect($adminToken->fresh())->not->toBeNull();
    expect($panel->call('dismissIssued')->viewData('issued'))->toBeNull();
    $panel->call('revoke', $token->id);
    expect($reader->accessTokens()->count())->toBe(0);

    $panel->set('newName', '  ')->call('create')->assertSet('problem', 'Gib dem Schlüssel einen Namen, etwa die App, die ihn nutzt.');
});

it('tells the app that something failed without handing out what went wrong inside', function (): void {
    [, $key] = issueKey(User::factory()->writer()->create(), canWrite: true);
    $note = app(Notes::class)->create(null, 'Einkauf', 'Milch');
    Note::observe(new class
    {
        public function saving(): void
        {
            throw new RuntimeException('SQLSTATE[HY000]: geheime Interna');
        }
    });

    $answer = mcp($key, 'tools/call', ['name' => 'appendToNote', 'arguments' => ['noteId' => $note->id, 'markdown' => 'Brot']])->assertOk();

    expect($answer->json('result.isError'))->toBeTrue()
        ->and($answer->json('result.content.0.text'))->toBe('Fehler: Das ging gerade nicht. Versuch es bitte noch einmal.');
});

it('answers in the language of the key\'s account – there is no session to ask', function (): void {
    [, $english] = issueKey(User::factory()->writer()->create(['preferences' => ['language' => 'en']]), canWrite: true);
    [, $german] = issueKey(User::factory()->writer()->create());

    $tools = mcp($english, 'tools/list')->assertOk()->json('result.tools');
    $search = collect($tools)->firstWhere('name', 'searchNotes');
    expect($search['description'])->toStartWith('Searches notes')
        ->and(mcp($english, 'initialize')->json('result.instructions'))->toContain('Find notes with searchNotes');

    $failed = mcp($english, 'tools/call', ['name' => 'readNote', 'arguments' => ['noteId' => 'n_gibtsnicht']])->assertOk();
    expect($failed->json('result.isError'))->toBeTrue()
        ->and($failed->json('result.content.0.text'))->toBe('Error: There is no note with this id.');

    $created = mcp($english, 'tools/call', ['name' => 'createNote', 'arguments' => ['title' => 'From Claude']]);
    expect($created->json('result.isError'))->toBeFalse()
        ->and($created->json('result.content.0.text'))->toStartWith('Note created, id: ');

    // The next request with a German account is German again.
    expect(mcp($german, 'tools/call', ['name' => 'readNote', 'arguments' => ['noteId' => 'n_gibtsnicht']])->json('result.content.0.text'))
        ->toBe('Fehler: Es gibt keine Notiz mit dieser id.');
});
