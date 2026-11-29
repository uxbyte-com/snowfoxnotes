<?php

declare(strict_types=1);

use App\Livewire\SignIn;
use App\Models\AccessToken;
use App\Models\OAuthClient;
use App\Models\User;
use App\Settings\InstanceSettings;
use Database\Factories\UserFactory;
use Livewire\Livewire;

/*
 * OAuth for MCP, the way claude.ai and ChatGPT go through it: find the
 * metadata, register, let the person agree, exchange the code with PKCE,
 * call /mcp, renew.
 */

const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

/** @return array{verifier: string, challenge: string} */
function pkce(): array
{
    $verifier = str_repeat('v', 20).bin2hex(random_bytes(16));

    return ['verifier' => $verifier, 'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
}

function registerClient(): string
{
    return test()->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => [CALLBACK],
        'token_endpoint_auth_method' => 'none',
        'grant_types' => ['authorization_code', 'refresh_token'],
    ])->assertCreated()->json('client_id');
}

/** @return array<string, string> */
function authorizeQuery(string $clientId, string $challenge, string $scope = 'notes:read notes:write'): array
{
    return [
        'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => CALLBACK,
        'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz',
        'scope' => $scope, 'resource' => route('mcp'),
    ];
}

/** The consent page's own key – each open consent page is answered by itself. */
function consentKey(string $html): string
{
    preg_match('/name="request" value="([^"]+)"/', $html, $match);

    return $match[1] ?? '';
}

/** Agrees as the signed-in person and returns the code from the redirect. */
function agree(string $clientId, string $challenge, string $access = 'write'): string
{
    $page = test()->get('/oauth/authorize?'.http_build_query(authorizeQuery($clientId, $challenge)))->assertOk()->assertSee('„Claude“ möchte');
    $location = test()->post('/oauth/authorize', ['decision' => 'allow', 'access' => $access, 'request' => consentKey((string) $page->getContent())])->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith(CALLBACK.'?');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    expect($query['state'])->toBe('xyz')->and($query['iss'])->toBe(rtrim(url('/'), '/'));

    return $query['code'];
}

/** @return array<string, mixed> */
function exchange(string $clientId, string $code, string $verifier): array
{
    return test()->post('/oauth/token', [
        'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier,
        'client_id' => $clientId, 'redirect_uri' => CALLBACK,
    ])->json();
}

beforeEach(function (): void {
    app(InstanceSettings::class)->setMcpEnabled(true);
});

it('tells apps where to sign in', function (): void {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate', 'Bearer realm="Snowfox Notes", resource_metadata="'.route('oauth.resource-metadata').'"');

    $this->getJson('/.well-known/oauth-protected-resource')->assertOk()
        ->assertJsonPath('resource', route('mcp'))
        ->assertJsonPath('authorization_servers.0', rtrim(url('/'), '/'));
    $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk();

    foreach (['/.well-known/oauth-authorization-server', '/.well-known/openid-configuration'] as $path) {
        $this->getJson($path)->assertOk()
            ->assertJsonPath('authorization_endpoint', route('oauth.authorize'))
            ->assertJsonPath('registration_endpoint', route('oauth.register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);
    }
});

it('registers apps, but only with safe return addresses', function (): void {
    expect(registerClient())->toStartWith('oc_');

    $this->postJson('/oauth/register', ['redirect_uris' => ['javascript:alert(1)']])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
    $this->postJson('/oauth/register', ['redirect_uris' => ['http://evil.example/cb']])->assertStatus(400);
    $this->postJson('/oauth/register', ['redirect_uris' => ['http://127.0.0.1:33418/callback']])->assertCreated();

    $confidential = $this->postJson('/oauth/register', ['redirect_uris' => [CALLBACK], 'token_endpoint_auth_method' => 'client_secret_post'])->assertCreated();
    expect($confidential->json('client_secret'))->toBeString();

    app(InstanceSettings::class)->setMcpEnabled(false);
    $this->postJson('/oauth/register', ['redirect_uris' => [CALLBACK]])->assertForbidden();
});

it('connects an app through sign-in, consent and PKCE', function (): void {
    $clientId = registerClient();
    ['verifier' => $verifier, 'challenge' => $challenge] = pkce();

    // Not signed in: to the sign-in page – and back afterwards.
    $this->get('/oauth/authorize?'.http_build_query(authorizeQuery($clientId, $challenge)))->assertRedirect(route('login'));
    // The service worker loading the offline view in the background must not take the place to return to.
    $this->get('/offline', ['Sec-Fetch-Mode' => 'cors'])->assertRedirect(route('login'));
    $mara = User::factory()->writer()->create(['name' => 'Mara']);
    Livewire::test(SignIn::class)->set('form.name', 'Mara')->set('form.password', UserFactory::PASSWORD)->call('submit')
        ->assertRedirectContains('/oauth/authorize?');

    $code = agree($clientId, $challenge);

    // A wrong verifier burns the code – it cannot be tried again.
    expect(exchange($clientId, $code, 'falsch'.$verifier)['error'])->toBe('invalid_grant')
        ->and(exchange($clientId, $code, $verifier)['error'])->toBe('invalid_grant');

    $tokens = exchange($clientId, agree($clientId, $challenge), $verifier);
    expect($tokens)->toMatchArray(['token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'notes:read notes:write']);

    $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Authorization' => 'Bearer '.$tokens['access_token']])->assertOk();
    expect(array_column($tools->json('result.tools'), 'name'))->toContain('createNote');

    $connection = AccessToken::sole();
    expect($connection->user->is($mara))->toBeTrue()->and($connection->viaOAuth())->toBeTrue()->and($connection->name)->toBe('Claude');
});

it('renews keys and lets the old ones go', function (): void {
    $this->signIn(User::factory()->writer()->create());
    $clientId = registerClient();
    ['verifier' => $verifier, 'challenge' => $challenge] = pkce();
    $first = exchange($clientId, agree($clientId, $challenge, 'read'), $verifier);
    expect($first['scope'])->toBe('notes:read');

    $second = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $first['refresh_token'], 'client_id' => $clientId])->assertOk()->json();
    expect($second['access_token'])->not->toBe($first['access_token']);

    $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
    $this->postJson('/mcp', $ping, ['Authorization' => 'Bearer '.$first['access_token']])->assertUnauthorized();
    $this->postJson('/mcp', $ping, ['Authorization' => 'Bearer '.$second['access_token']])->assertOk();
    $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $first['refresh_token'], 'client_id' => $clientId])
        ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    // Agreeing again renews the same connection instead of adding one.
    exchange($clientId, agree($clientId, $challenge, 'read'), $verifier);
    expect(AccessToken::count())->toBe(1);

    // An expired key no longer opens anything.
    AccessToken::query()->update(['expires_at' => now()->subMinute()]);
    $this->postJson('/mcp', $ping, ['Authorization' => 'Bearer '.$second['access_token']])->assertUnauthorized();
});

it('sends a refusal back and never lets a reader write', function (): void {
    $this->signIn(User::factory()->reader()->create());
    $clientId = registerClient();
    ['verifier' => $verifier, 'challenge' => $challenge] = pkce();

    $page = $this->get('/oauth/authorize?'.http_build_query(authorizeQuery($clientId, $challenge)))->assertOk()->assertSee('nur lesen');
    $this->post('/oauth/authorize', ['decision' => 'deny', 'request' => consentKey((string) $page->getContent())])->assertRedirect(CALLBACK.'?error=access_denied&state=xyz&iss='.rawurlencode(rtrim(url('/'), '/')));

    $tokens = exchange($clientId, agree($clientId, $challenge, 'write'), $verifier);
    expect($tokens['scope'])->toBe('notes:read');
});

it('turns away requests that do not fit the registration', function (): void {
    $this->signIn(User::factory()->writer()->create());
    $clientId = registerClient();
    ['challenge' => $challenge] = pkce();

    $this->get('/oauth/authorize?'.http_build_query(['client_id' => 'oc_unbekannt'] + authorizeQuery($clientId, $challenge)))->assertOk()->assertSee('nicht angemeldet');
    $this->get('/oauth/authorize?'.http_build_query(['redirect_uri' => 'https://evil.example/cb'] + authorizeQuery($clientId, $challenge)))->assertOk()->assertSee('passt nicht');
    // Without PKCE: shown here, never sent on to the app's address unasked – that would be an open redirect.
    $this->get('/oauth/authorize?'.http_build_query(['code_challenge_method' => 'plain'] + authorizeQuery($clientId, $challenge)))
        ->assertOk()->assertSee('unvollständige Anfrage');
    $this->get('/oauth/authorize?'.http_build_query(['response_type' => 'token'] + authorizeQuery($clientId, $challenge)))
        ->assertOk()->assertSee('unvollständige Anfrage');
    $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => 'x', 'code_verifier' => 'y', 'client_id' => 'oc_unbekannt'])->assertUnauthorized();
});

it('answers each open consent page by itself', function (): void {
    $this->signIn(User::factory()->writer()->create());
    ['challenge' => $challenge] = pkce();
    $first = consentKey((string) $this->get('/oauth/authorize?'.http_build_query(authorizeQuery(registerClient(), $challenge)))->getContent());
    $second = consentKey((string) $this->get('/oauth/authorize?'.http_build_query(authorizeQuery(registerClient(), $challenge)))->getContent());

    expect($first)->not->toBe($second);
    $this->post('/oauth/authorize', ['decision' => 'allow', 'access' => 'read', 'request' => $second])->assertRedirectContains(CALLBACK.'?code=');
    $this->post('/oauth/authorize', ['decision' => 'allow', 'access' => 'read', 'request' => $first])->assertRedirectContains(CALLBACK.'?code=');
    // Answered once – the same page cannot hand out a second code.
    $this->post('/oauth/authorize', ['decision' => 'allow', 'access' => 'read', 'request' => $first])->assertOk()->assertDontSee('code=');
});

it('clears away codes, connections and registrations that lead nowhere any more', function (): void {
    $this->signIn(User::factory()->writer()->create());
    $unused = registerClient();
    ['verifier' => $verifier, 'challenge' => $challenge] = pkce();
    $connected = registerClient();
    exchange($connected, agree($connected, $challenge), $verifier);
    $expired = registerClient();
    exchange($expired, agree($expired, $challenge), $verifier);
    AccessToken::where('client_id', $expired)->update(['refresh_expires_at' => now()->subMinute()]);

    $this->travel(2)->days();
    registerClient();

    expect(OAuthClient::find($unused))->toBeNull()
        ->and(OAuthClient::find($expired))->toBeNull()
        ->and(OAuthClient::find($connected))->not->toBeNull()
        ->and(AccessToken::where('client_id', $connected)->exists())->toBeTrue();
});
