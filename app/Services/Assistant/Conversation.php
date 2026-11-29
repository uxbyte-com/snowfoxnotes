<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\ActionStatus;
use Illuminate\Support\Str;

/**
 * The state of a conversation with the assistant:
 * - `history`: messages in the chat API format, what the model remembers,
 * - `pending`: tool calls waiting for the user's decision,
 * - `entries`: what the chat panel shows (bubbles and proposal cards).
 *
 * @phpstan-type Message array<string, mixed>
 * @phpstan-type PendingCall array{name:string, arguments:string}
 * @phpstan-type Action array{callId:string, title:string, detail:?string, preview:?array{before:string, after:string}, status:string, error?:?string}
 * @phpstan-type Entry array{id:string, role:string, text:string, actions?:list<Action>}
 */
final class Conversation
{
    /** Messages kept in memory – older ones drop out. */
    private const MAX_HISTORY = 40;

    private const MAX_ENTRIES = 80;

    /**
     * @param  list<Message>  $history
     * @param  array<string, PendingCall>  $pending
     * @param  list<Entry>  $entries
     */
    public function __construct(
        public array $history = [],
        public array $pending = [],
        public array $entries = [],
    ) {}

    /** @param  array{history?:list<Message>, pending?:array<string, PendingCall>, entries?:list<Entry>}  $state */
    public static function fromArray(array $state): self
    {
        return new self($state['history'] ?? [], $state['pending'] ?? [], $state['entries'] ?? []);
    }

    /**
     * The state to store: trimmed to its limits. A tool result without the
     * call before it is rejected by the API, so such a head is dropped.
     *
     * @return array{history:list<Message>, pending:array<string, PendingCall>, entries:list<Entry>}
     */
    public function toArray(): array
    {
        $history = array_slice($this->history, -self::MAX_HISTORY);
        while ($history !== [] && ($history[0]['role'] ?? '') === 'tool') {
            array_shift($history);
        }

        return [
            'history' => $history,
            'pending' => $this->pending,
            'entries' => array_slice($this->entries, -self::MAX_ENTRIES),
        ];
    }

    public function addUserMessage(string $message): void
    {
        $this->history[] = ['role' => 'user', 'content' => $message];
        $this->entries[] = ['id' => self::newId(), 'role' => 'user', 'text' => $message];
    }

    public function addError(string $message): void
    {
        $this->entries[] = ['id' => self::newId(), 'role' => 'error', 'text' => $message];
    }

    public function addToolResult(string $callId, string $content): void
    {
        $this->history[] = ['role' => 'tool', 'tool_call_id' => $callId, 'content' => $content];
    }

    /** Open proposals expire with a new question. */
    public function expirePending(): void
    {
        foreach (array_keys($this->pending) as $callId) {
            $this->addToolResult($callId, 'Der Nutzer hat nicht entschieden.');
            $this->markAction($callId, ActionStatus::Rejected);
        }
        $this->pending = [];
    }

    /** @return PendingCall|null removes and returns the waiting call */
    public function takePending(string $callId): ?array
    {
        $call = $this->pending[$callId] ?? null;
        unset($this->pending[$callId]);

        return $call;
    }

    public function hasPending(): bool
    {
        return $this->pending !== [];
    }

    public function markAction(string $callId, ActionStatus $status, ?string $error = null): void
    {
        foreach ($this->entries as &$entry) {
            foreach ($entry['actions'] ?? [] as $index => $action) {
                if ($action['callId'] === $callId) {
                    $entry['actions'][$index]['status'] = $status->value;
                    $entry['actions'][$index]['error'] = $error;
                }
            }
        }
    }

    public static function newId(): string
    {
        return Str::random(10);
    }
}
