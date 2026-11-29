<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\AccessToken;
use App\Services\Assistant\Proposal;
use App\Services\Assistant\ToolRegistry;
use App\Support\Locale;
use Throwable;

/**
 * The Model Context Protocol, as far as an AI app needs it to work with the
 * notes: initialize, ping, tools/list and tools/call (JSON-RPC 2.0).
 *
 * The tools are the assistant's (App\Services\Assistant\ToolRegistry). There a
 * person confirms every change in the chat; here the AI app asks its user
 * before it calls a tool, so a change is carried out at once.
 */
final readonly class McpServer
{
    /** Newest first – an unknown version from the client gets the newest. */
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private ToolRegistry $tools) {}

    /**
     * Answers one message. Null for notifications and for the app's answers
     * to questions of ours – neither gets an answer.
     *
     * There is no session: the answer – tool descriptions, results, errors –
     * comes in the language of the key's account.
     *
     * @param  array<mixed>  $message
     * @return array<string, mixed>|null
     */
    public function handle(array $message, AccessToken $token): ?array
    {
        Locale::apply(Locale::for($token->user));
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;
        // We never ask, but an app may still answer (a result or an error, no method).
        if (($message['jsonrpc'] ?? null) === '2.0' && $method === null && (array_key_exists('result', $message) || array_key_exists('error', $message))) {
            return null;
        }
        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
            return self::error($id, -32600, __('Keine gültige JSON-RPC-Anfrage.'));
        }
        if (! array_key_exists('id', $message)) {
            return null;
        }
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($method) {
            'initialize' => self::result($id, $this->initialize($params)),
            'ping' => self::result($id, (object) []),
            'tools/list' => self::result($id, ['tools' => $this->toolList($token)]),
            'tools/call' => $this->call($id, $params, $token),
            default => self::error($id, -32601, __('Unbekannte Methode „:method“.', ['method' => $method])),
        };
    }

    /** @return array<string, mixed> */
    public static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /** @return array<string, mixed> */
    private static function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @param  array<mixed>  $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'snowfox-notes', 'title' => 'Snowfox Notes', 'version' => (string) config('notes.version')],
            'instructions' => implode("\n", [
                __('Snowfox Notes: die Notizen, Ordner, Labels und PDFs eines Kontos.'),
                __('Finde Notizen mit searchNotes und lies sie mit readNote, bevor du sie änderst; listFolders zeigt die Ordner mit ihren ids.'),
                __('Notizen sind Markdown. Änderungen gelten sofort für alle Konten dieser Instanz.'),
                __('Ein Block zum Aufdecken – etwa eine Karteikarte – ist ein zugeklapptes Callout: „> [!spoiler]- Frage“, darunter die Antwort in Zeilen mit „> “. Die Antwort bleibt verdeckt, bis man sie antippt. Wer abfragen soll, nennt erst nur die Frage.'),
                __('Gelöschtes landet im Papierkorb und lässt sich dort wiederherstellen.'),
            ]),
        ];
    }

    /**
     * What this key may call: reading tools always, changing ones only with
     * write access – what the app does not know, it cannot try.
     *
     * @return list<array<string, mixed>>
     */
    private function toolList(AccessToken $token): array
    {
        $list = [];
        foreach ($this->tools->definitions($token->mayWrite()) as $definition) {
            $name = (string) $definition['name'];
            $writes = $this->tools->writes($name);
            $list[] = [
                'name' => $name,
                'description' => $definition['description'],
                'inputSchema' => $definition['parameters'],
                'annotations' => [
                    'readOnlyHint' => ! $writes,
                    // Trashing can be undone, but it takes things out of sight.
                    'destructiveHint' => $writes && str_starts_with($name, 'trash'),
                    'openWorldHint' => false,
                ],
            ];
        }

        return $list;
    }

    /**
     * @param  array<mixed>  $params
     * @return array<string, mixed>
     */
    private function call(mixed $id, array $params, AccessToken $token): array
    {
        $name = $params['name'] ?? null;
        if (! is_string($name) || ! $this->tools->has($name)) {
            return self::error($id, -32602, __('Unbekanntes Werkzeug.'));
        }
        $arguments = $params['arguments'] ?? [];
        if (! is_array($arguments)) {
            return self::error($id, -32602, __('Die Argumente müssen ein Objekt sein.'));
        }

        $outcome = $this->tools->evaluate($name, (string) json_encode((object) $arguments), $token->mayWrite());
        if ($outcome instanceof Proposal) {
            try {
                $outcome = ($outcome->run)();
            } catch (Throwable $error) {
                $outcome = ToolRegistry::failure($error);
            }
        }

        return self::result($id, [
            'content' => [['type' => 'text', 'text' => $outcome]],
            'isError' => ToolRegistry::failed($outcome),
        ]);
    }
}
