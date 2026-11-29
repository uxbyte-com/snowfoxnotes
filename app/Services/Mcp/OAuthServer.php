<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\AccessToken;
use App\Models\OAuthClient;
use App\Models\OAuthCode;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * OAuth 2.1 for MCP, as claude.ai and ChatGPT expect it: the app finds this
 * server through the metadata, registers itself (RFC 7591), sends the person
 * here to agree, and exchanges the code – secured with PKCE (S256) – for a
 * key that lasts an hour and a refresh key that lasts 90 days.
 *
 * Connections are rows in access_tokens (App\Models\AccessToken); a renewal
 * rotates both keys in the same row, so the list shows one entry per app.
 */
final readonly class OAuthServer
{
    public const SCOPE_READ = 'notes:read';

    public const SCOPE_WRITE = 'notes:write';

    private const REFRESH_PREFIX = 'sfr_';

    private const ACCESS_SECONDS = 3600;

    private const REFRESH_DAYS = 90;

    private const CODE_MINUTES = 10;

    /**
     * Protected Resource Metadata (RFC 9728): who issues keys for /mcp.
     *
     * @return array<string, string|list<string>>
     */
    public function resourceMetadata(): array
    {
        return [
            'resource' => route('mcp'),
            'authorization_servers' => [$this->issuer()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => [self::SCOPE_READ, self::SCOPE_WRITE],
            'resource_name' => 'Snowfox Notes',
        ];
    }

    /**
     * Authorization Server Metadata (RFC 8414).
     *
     * @return array<string, string|bool|list<string>>
     */
    public function serverMetadata(): array
    {
        return [
            'issuer' => $this->issuer(),
            'authorization_endpoint' => route('oauth.authorize'),
            'token_endpoint' => route('oauth.token'),
            'registration_endpoint' => route('oauth.register'),
            'scopes_supported' => [self::SCOPE_READ, self::SCOPE_WRITE],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    /** Where the WWW-Authenticate header of /mcp points to. */
    public function resourceMetadataUrl(): string
    {
        return route('oauth.resource-metadata');
    }

    /**
     * Dynamic Client Registration.
     *
     * @param  array<mixed>  $request
     * @return array<string, mixed> the registration answer, or ['error' => …]
     */
    public function register(array $request): array
    {
        $uris = $request['redirect_uris'] ?? null;
        if (! is_array($uris) || $uris === [] || count($uris) > 10) {
            return self::failure('invalid_redirect_uri', __('redirect_uris fehlt.'));
        }
        foreach ($uris as $uri) {
            if (! is_string($uri) || ! self::acceptableRedirect($uri)) {
                return self::failure('invalid_redirect_uri', __('Diese Rücksprungadresse ist nicht erlaubt.'));
            }
        }
        $method = $request['token_endpoint_auth_method'] ?? 'none';
        if (! in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            return self::failure('invalid_client_metadata', __('Diese Art der Anmeldung am Token-Endpunkt gibt es hier nicht.'));
        }
        $name = is_string($request['client_name'] ?? null) ? Str::limit(trim($request['client_name']), 97) : '';
        $this->prune();

        $secret = $method === 'none' ? null : Str::random(48);
        $client = OAuthClient::forceCreate([
            'name' => $name !== '' ? $name : __('KI-App'),
            'redirect_uris' => array_values($uris),
            'secret_hash' => $secret !== null ? hash('sha256', $secret) : null,
        ]);

        return array_filter([
            'client_id' => $client->id,
            'client_secret' => $secret,
            'client_id_issued_at' => $client->created_at?->getTimestamp(),
            'client_secret_expires_at' => $secret !== null ? 0 : null,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $method,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Clears away what no longer leads anywhere: codes past their ten minutes,
     * connections whose renewal ran out, and registrations nobody connected
     * with within a day. Runs with every registration – anyone may register,
     * so the table must not just grow.
     */
    public function prune(): void
    {
        OAuthCode::query()->where('expires_at', '<', now())->delete();
        AccessToken::query()->whereNotNull('client_id')->where('refresh_expires_at', '<', now())->delete();
        OAuthClient::query()
            ->where('created_at', '<', now()->subDay())
            ->whereNotIn('id', OAuthCode::query()->select('client_id'))
            ->whereNotIn('id', AccessToken::query()->whereNotNull('client_id')->select('client_id'))
            ->delete();
    }

    /**
     * Checks a request to /oauth/authorize. Every problem comes as `fatal` and
     * is shown here – nothing is sent back to the app before the person agreed:
     * anyone may register a client with any address, and an error answer that
     * goes there unasked would make this site an open redirect for phishing.
     *
     * @param  array<mixed>  $query
     * @return array{client: OAuthClient, redirect_uri: string, state: ?string, challenge: string, write: bool}|array{fatal: string}
     */
    public function checkAuthorization(array $query): array
    {
        $client = is_string($query['client_id'] ?? null) ? OAuthClient::find($query['client_id']) : null;
        if ($client === null) {
            return ['fatal' => __('Diese App ist hier nicht angemeldet. Verbinde sie bitte noch einmal von vorn.')];
        }
        $redirect = $query['redirect_uri'] ?? null;
        if ($redirect === null && count($client->redirect_uris) === 1) {
            $redirect = $client->redirect_uris[0];
        }
        if (! is_string($redirect) || ! in_array($redirect, $client->redirect_uris, true)) {
            return ['fatal' => __('Die Rücksprungadresse der App passt nicht zu ihrer Anmeldung.')];
        }
        $state = is_string($query['state'] ?? null) ? $query['state'] : null;

        $error = match (true) {
            ($query['response_type'] ?? null) !== 'code' => 'unsupported_response_type',
            ! is_string($query['code_challenge'] ?? null) || ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $query['code_challenge']) => 'invalid_request',
            ($query['code_challenge_method'] ?? null) !== 'S256' => 'invalid_request',
            isset($query['resource']) && ! $this->isOwnResource($query['resource']) => 'invalid_target',
            default => null,
        };
        if ($error !== null) {
            return ['fatal' => __('Die App hat eine unvollständige Anfrage geschickt (:error). Verbinde sie bitte noch einmal von vorn.', ['error' => $error])];
        }

        $scopes = is_string($query['scope'] ?? null) ? explode(' ', $query['scope']) : [];

        return [
            'client' => $client,
            'redirect_uri' => $redirect,
            'state' => $state,
            'challenge' => (string) $query['code_challenge'],
            // What the app asks for; the person decides in the end.
            'write' => $scopes === [] || in_array(self::SCOPE_WRITE, $scopes, true),
        ];
    }

    /** The person agreed: a code for the app, on its way back to it. */
    public function approve(User $user, OAuthClient $client, string $redirect, string $challenge, ?string $state, bool $canWrite): string
    {
        $code = Str::random(48);
        OAuthCode::forceCreate([
            'hash' => hash('sha256', $code),
            'client_id' => $client->id,
            'user_id' => $user->id,
            'redirect_uri' => $redirect,
            'code_challenge' => $challenge,
            'can_write' => $canWrite && $user->canWrite(),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        return self::withQuery($redirect, ['code' => $code, 'state' => $state, 'iss' => $this->issuer()]);
    }

    public function deny(string $redirect, ?string $state): string
    {
        return self::withQuery($redirect, ['error' => 'access_denied', 'state' => $state, 'iss' => $this->issuer()]);
    }

    /**
     * The token endpoint: a code or a refresh key in, a fresh pair of keys out.
     *
     * @param  array<mixed>  $request  the form fields
     * @return array<string, mixed> the answer, or ['error' => …]
     */
    public function token(array $request, ?string $basicId, ?string $basicSecret): array
    {
        $clientId = $basicId ?? (is_string($request['client_id'] ?? null) ? $request['client_id'] : null);
        $secret = $basicSecret ?? (is_string($request['client_secret'] ?? null) ? $request['client_secret'] : null);
        $client = $clientId !== null ? OAuthClient::find($clientId) : null;
        if ($client === null || ($client->isConfidential() && ($secret === null || ! hash_equals((string) $client->secret_hash, hash('sha256', $secret))))) {
            return self::failure('invalid_client', __('Die App ließ sich nicht erkennen.'));
        }

        return match ($request['grant_type'] ?? null) {
            'authorization_code' => $this->exchangeCode($client, $request),
            'refresh_token' => $this->refresh($client, $request),
            default => self::failure('unsupported_grant_type', __('Diese Art von Anfrage gibt es hier nicht.')),
        };
    }

    /**
     * @param  array<mixed>  $request
     * @return array<string, mixed>
     */
    private function exchangeCode(OAuthClient $client, array $request): array
    {
        $plain = $request['code'] ?? null;
        $verifier = $request['code_verifier'] ?? null;
        if (! is_string($plain) || ! is_string($verifier)) {
            return self::failure('invalid_request', __('code und code_verifier fehlen.'));
        }
        $code = OAuthCode::find(hash('sha256', $plain));
        // Single use, whatever happens next – and only the request that actually deletes it may go on:
        // two at once would otherwise both get keys.
        $claimed = $code !== null && OAuthCode::whereKey($code->hash)->delete() === 1;
        if ($code === null || ! $claimed || $code->expires_at->isPast() || $code->client_id !== $client->id
            || ($request['redirect_uri'] ?? $code->redirect_uri) !== $code->redirect_uri
            || ! hash_equals($code->code_challenge, self::challengeOf($verifier))) {
            return self::failure('invalid_grant', __('Der Code gilt nicht (mehr).'));
        }
        $user = User::find($code->user_id);
        if ($user === null) {
            return self::failure('invalid_grant', __('Das Konto gibt es nicht mehr.'));
        }

        // One connection per app and account: agreeing again renews it.
        $owner = ['user_id' => $user->id, 'client_id' => $client->id];
        $connection = AccessToken::where($owner)->first() ?? (new AccessToken)->forceFill($owner);
        // access_tokens.name holds 60 characters, a client's name up to 100.
        $connection->forceFill(['name' => mb_substr($client->name, 0, 60), 'can_write' => $code->can_write && $user->canWrite()]);

        return $this->rotate($connection);
    }

    /**
     * @param  array<mixed>  $request
     * @return array<string, mixed>
     */
    private function refresh(OAuthClient $client, array $request): array
    {
        $plain = $request['refresh_token'] ?? null;
        $connection = is_string($plain) ? AccessToken::with('user')->where('refresh_hash', hash('sha256', $plain))->first() : null;
        if ($connection === null || $connection->client_id !== $client->id || $connection->refresh_expires_at?->isPast() !== false) {
            return self::failure('invalid_grant', __('Der Erneuerungsschlüssel gilt nicht (mehr).'));
        }

        // can_write stays as agreed: AccessToken::mayWrite() checks the role on every call, so a reader
        // writes nothing anyway – and someone made a reader for a while gets writing back with their role.
        return $this->rotate($connection);
    }

    /** @return array<string, mixed> new keys for the connection, the old ones stop working */
    private function rotate(AccessToken $connection): array
    {
        $access = AccessTokens::PREFIX.Str::random(40);
        $refresh = self::REFRESH_PREFIX.Str::random(48);
        $connection->forceFill([
            'hash' => hash('sha256', $access),
            'hint' => substr($access, -4),
            'expires_at' => now()->addSeconds(self::ACCESS_SECONDS),
            'refresh_hash' => hash('sha256', $refresh),
            'refresh_expires_at' => now()->addDays(self::REFRESH_DAYS),
        ])->save();

        return [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_SECONDS,
            'refresh_token' => $refresh,
            'scope' => $connection->can_write ? self::SCOPE_READ.' '.self::SCOPE_WRITE : self::SCOPE_READ,
        ];
    }

    /** The app's address, as the issuer – no trailing slash. */
    private function issuer(): string
    {
        return rtrim(url('/'), '/');
    }

    private function isOwnResource(mixed $resource): bool
    {
        return is_string($resource) && in_array(rtrim($resource, '/'), [rtrim(route('mcp'), '/'), $this->issuer()], true);
    }

    /**
     * HTTPS anywhere, plain HTTP only back to this very machine (desktop apps),
     * and an app's own scheme (`cursor://…`) – never `javascript:` and friends.
     */
    private static function acceptableRedirect(string $uri): bool
    {
        $parts = parse_url($uri);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme === '' || isset($parts['fragment']) || mb_strlen($uri) > 2000) {
            return false;
        }

        return match ($scheme) {
            'https' => isset($parts['host']),
            'http' => in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true),
            'javascript', 'data', 'file', 'vbscript', 'about', 'blob' => false,
            default => (bool) preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme),
        };
    }

    private static function challengeOf(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** @param  array<string, string|null>  $params */
    private static function withQuery(string $uri, array $params): string
    {
        $query = http_build_query(array_filter($params, fn (?string $value): bool => $value !== null), '', '&', PHP_QUERY_RFC3986);

        return $uri.(str_contains($uri, '?') ? '&' : '?').$query;
    }

    /** @return array{error: string, error_description: string} */
    private static function failure(string $error, string $description): array
    {
        return ['error' => $error, 'error_description' => $description];
    }
}
