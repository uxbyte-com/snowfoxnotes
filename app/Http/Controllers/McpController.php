<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AccessToken;
use App\Services\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The MCP endpoint (Streamable HTTP): every message comes as a POST and gets
 * its answer as JSON right away. No session, no event stream – each call
 * stands on its own, which suits a PHP host.
 */
final class McpController extends Controller
{
    public function handle(Request $request, McpServer $server): JsonResponse|Response
    {
        /** @var AccessToken $token */
        $token = $request->attributes->get('accessToken');
        $message = json_decode($request->getContent(), true);

        if (! is_array($message)) {
            return response()->json(McpServer::error(null, -32700, __('Die Anfrage war kein gültiges JSON.')), 400);
        }

        // Older clients may still send several messages at once.
        if (array_is_list($message)) {
            $answers = array_values(array_filter(array_map(
                fn (mixed $single): ?array => is_array($single) ? $server->handle($single, $token) : McpServer::error(null, -32600, __('Keine gültige JSON-RPC-Anfrage.')),
                $message,
            )));

            return $answers === [] ? response()->noContent(202) : response()->json($answers);
        }

        $answer = $server->handle($message, $token);

        // Notifications and answers from the client are only taken note of.
        return $answer === null ? response()->noContent(202) : response()->json($answer);
    }

    /** No event stream from the server – the protocol asks for 405 then. */
    public function stream(): Response
    {
        return response()->noContent(405)->header('Allow', 'POST');
    }
}
