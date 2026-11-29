<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Mcp\AccessTokens;
use App\Services\Mcp\OAuthServer;
use App\Settings\InstanceSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an AI app in with its access key (`Authorization: Bearer sfn_…`) – no
 * session, no cookie. The request then runs as the key's account, so authors
 * and permissions are the same as in the browser.
 */
final readonly class AuthenticateMcp
{
    public function __construct(private AccessTokens $tokens, private OAuthServer $oauth, private InstanceSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->mcpEnabled()) {
            return response()->json(['error' => __('MCP ist auf dieser Instanz ausgeschaltet. Ein Admin schaltet es unter Einstellungen → MCP-Server ein.')], 403);
        }

        $token = $this->tokens->find((string) $request->bearerToken());
        if ($token === null) {
            // Points apps that sign in themselves (claude.ai, ChatGPT) to the OAuth metadata.
            $challenge = 'Bearer realm="Snowfox Notes", resource_metadata="'.$this->oauth->resourceMetadataUrl().'"';

            return response()->json(['error' => __('Zugangsschlüssel fehlt oder gilt nicht mehr.')], 401, ['WWW-Authenticate' => $challenge]);
        }

        Auth::setUser($token->user);
        $request->attributes->set('accessToken', $token);
        $this->tokens->touch($token);

        return $next($request);
    }
}
