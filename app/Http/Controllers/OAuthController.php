<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\OAuthClient;
use App\Models\User;
use App\Services\Mcp\OAuthServer;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * OAuth for AI apps (App\Services\Mcp\OAuthServer): the metadata, the
 * registration and the token endpoint without a session; the page where the
 * signed-in person agrees with one.
 */
final class OAuthController extends Controller
{
    /**
     * The pending requests between consent page and decision, by a random key
     * the form sends back: two open consent pages must not answer each other.
     */
    private const PENDING = 'oauth.pending';

    /** Open requests per session – older ones expire. */
    private const MAX_PENDING = 5;

    public function resourceMetadata(OAuthServer $server): JsonResponse
    {
        return response()->json($server->resourceMetadata());
    }

    public function serverMetadata(OAuthServer $server): JsonResponse
    {
        return response()->json($server->serverMetadata());
    }

    public function register(Request $request, OAuthServer $server, InstanceSettings $settings): JsonResponse
    {
        if (! $settings->mcpEnabled()) {
            return response()->json(['error' => 'access_denied', 'error_description' => __('MCP ist auf dieser Instanz ausgeschaltet.')], 403);
        }
        $answer = $server->register($request->json()->all());

        return response()->json($answer, isset($answer['error']) ? 400 : 201);
    }

    public function token(Request $request, OAuthServer $server, InstanceSettings $settings): JsonResponse
    {
        if (! $settings->mcpEnabled()) {
            return self::noStore(response()->json(['error' => 'access_denied', 'error_description' => __('MCP ist auf dieser Instanz ausgeschaltet.')], 403));
        }
        $answer = $server->token($request->post(), $request->getUser(), $request->getPassword());
        $status = match ($answer['error'] ?? null) {
            null => 200,
            'invalid_client' => 401,
            default => 400,
        };

        return self::noStore(response()->json($answer, $status));
    }

    /** The consent page – reached signed in; the sign-in brings one back here. */
    public function authorize(Request $request, OAuthServer $server, InstanceSettings $settings): View|RedirectResponse
    {
        if (! $settings->mcpEnabled()) {
            return view('oauth.problem', ['message' => __('Auf dieser Instanz ist MCP ausgeschaltet. Ein Admin schaltet es unter Einstellungen → MCP-Server ein.')]);
        }
        $check = $server->checkAuthorization($request->query());
        if (isset($check['fatal'])) {
            return view('oauth.problem', ['message' => $check['fatal']]);
        }

        $key = Str::random(32);
        $pending = array_slice((array) $request->session()->get(self::PENDING, []), -(self::MAX_PENDING - 1), null, true);
        $pending[$key] = [
            'client' => $check['client']->id,
            'redirect_uri' => $check['redirect_uri'],
            'state' => $check['state'],
            'challenge' => $check['challenge'],
        ];
        $request->session()->put(self::PENDING, $pending);

        return view('oauth.authorize', [
            'client' => $check['client'],
            'host' => (string) parse_url($check['redirect_uri'], PHP_URL_HOST) ?: $check['redirect_uri'],
            'user' => $this->user($request),
            'wantsWrite' => $check['write'],
            'request' => $key,
        ]);
    }

    public function decide(Request $request, OAuthServer $server, InstanceSettings $settings): View|RedirectResponse
    {
        $all = (array) $request->session()->get(self::PENDING, []);
        $key = (string) $request->input('request');
        /** @var array{client: string, redirect_uri: string, state: ?string, challenge: string}|null $pending */
        $pending = $all[$key] ?? null;
        unset($all[$key]);
        $request->session()->put(self::PENDING, $all);
        $client = $pending !== null ? OAuthClient::find($pending['client']) : null;
        if ($pending === null || $client === null || ! $settings->mcpEnabled()) {
            return view('oauth.problem', ['message' => __('Diese Anfrage ist abgelaufen. Starte die Verbindung in deiner KI-App bitte noch einmal.')]);
        }

        if ($request->input('decision') !== 'allow') {
            return redirect()->away($server->deny($pending['redirect_uri'], $pending['state']));
        }

        return redirect()->away($server->approve(
            $this->user($request),
            $client,
            $pending['redirect_uri'],
            $pending['challenge'],
            $pending['state'],
            $request->input('access') === 'write',
        ));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** Keys must not land in any cache. */
    private static function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }
}
