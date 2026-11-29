<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\ActionStatus;
use App\Enums\StreamEvent;
use App\Exceptions\AiRequestFailed;
use App\Services\Ai\AiClient;
use App\Services\Ai\ChatResult;
use App\Services\Ai\ToolCall;
use Closure;
use Throwable;

/**
 * The assistant's loop: carry out the user's decisions, ask the AI, run
 * reading tools at once and turn writing ones into proposals that wait.
 *
 * Everything that happens goes out as events through `$emit`.
 *
 * @phpstan-import-type Action from Conversation
 */
final readonly class AssistantRunner
{
    /** Rounds per request at most, so the AI does not go round in circles. */
    private const MAX_ROUNDS = 6;

    public function __construct(
        private AiClient $ai,
        private ToolRegistry $tools,
        private SystemPrompt $systemPrompt,
    ) {}

    /**
     * Applies the decisions about open proposals. Returns false while some
     * are still undecided – then nothing goes on yet.
     *
     * @param  array<string, bool>  $decisions  call id => accepted
     * @param  Closure(StreamEvent, array<string, mixed>): void  $emit
     */
    public function decide(Conversation $conversation, array $decisions, bool $mayWrite, Closure $emit): bool
    {
        $changed = [];
        foreach ($decisions as $callId => $accepted) {
            $call = $conversation->takePending((string) $callId);
            if ($call === null) {
                continue;
            }
            [$status, $result] = $accepted
                ? $this->carryOut($call['name'], $call['arguments'], $mayWrite, $changed)
                : [ActionStatus::Rejected, 'Der Nutzer hat diese Änderung abgelehnt.'];
            $error = $status === ActionStatus::Failed ? $result : null;
            $conversation->addToolResult((string) $callId, $result);
            $conversation->markAction((string) $callId, $status, $error);
            $emit(StreamEvent::Decided, ['callId' => (string) $callId, 'status' => $status->value, 'error' => $error]);
        }
        $emit(StreamEvent::Changed, ['notes' => array_values(array_unique($changed))]);
        if ($conversation->hasPending()) {
            $emit(StreamEvent::Await, []);

            return false;
        }

        return true;
    }

    /**
     * Rounds with the AI until it answers without tools, proposes changes
     * or runs out of rounds.
     *
     * @param  Closure(StreamEvent, array<string, mixed>): void  $emit
     */
    public function answer(Conversation $conversation, ?string $noteId, ?int $page, bool $mayWrite, Closure $emit): void
    {
        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $entryId = Conversation::newId();
            $emit(StreamEvent::Start, ['id' => $entryId]);
            $onDelta = fn (string $delta) => $emit(StreamEvent::Delta, ['id' => $entryId, 'text' => $delta]);
            [$result, $notice] = $this->ask(
                [['role' => 'system', 'content' => $this->systemPrompt->build($noteId, $page, $mayWrite)], ...$conversation->history],
                $mayWrite,
                $onDelta,
            );
            $conversation->history[] = $this->assistantMessage($result);
            $entry = ['id' => $entryId, 'role' => 'assistant', 'text' => $notice.$result->content, 'actions' => []];

            if (! $result->wantsTools()) {
                if (trim($result->content) === '') {
                    $entry['text'] = __('Fertig.');
                    $emit(StreamEvent::Delta, ['id' => $entryId, 'text' => $entry['text']]);
                }
                $conversation->entries[] = $entry;

                return;
            }

            foreach ($result->toolCalls as $call) {
                $action = $this->handleToolCall($conversation, $call, $mayWrite, $emit);
                if ($action !== null) {
                    $entry['actions'][] = $action;
                    $emit(StreamEvent::Proposal, ['id' => $entryId, 'action' => $action]);
                }
            }
            $conversation->entries[] = $entry;

            if ($conversation->hasPending()) {
                $emit(StreamEvent::Await, []);

                return;
            }
        }

        $message = __('Abgebrochen: Die KI hat zu viele Schritte hintereinander gemacht.');
        $conversation->addError($message);
        $emit(StreamEvent::Error, ['message' => $message]);
    }

    /**
     * One request with the tools. A model that knows none – small models on an
     * own server – gets the question again without them: it can still talk
     * about the open note, and the person reads why it cannot search or change
     * anything. That is remembered for a day, so the next question goes
     * straight there.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  Closure(string): void  $onDelta
     * @return array{0: ChatResult, 1: string} the answer and the notice that came before it
     */
    private function ask(array $messages, bool $mayWrite, Closure $onDelta): array
    {
        if (! $this->ai->refusesTools()) {
            try {
                return [$this->ai->chat($messages, $this->tools->definitions($mayWrite), $onDelta), ''];
            } catch (AiRequestFailed $failure) {
                if (! AiClient::refusedTools($failure)) {
                    throw $failure;
                }
                $this->ai->rememberRefusedTools();
            }
        }
        $notice = '_'.__('Dieses Modell kann keine Werkzeuge: Ich sehe nur die offene Notiz und kann weder suchen noch etwas ändern.').'_'."\n\n";
        $onDelta($notice);

        return [$this->ai->chat(self::withoutTools($messages), onDelta: $onDelta), $notice];
    }

    /**
     * The conversation as a model without tools can take it: no tool results,
     * no tool calls – what was said stays.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private static function withoutTools(array $messages): array
    {
        $plain = [];
        foreach ($messages as $message) {
            if (($message['role'] ?? null) === 'tool') {
                continue;
            }
            unset($message['tool_calls']);
            if (($message['role'] ?? null) === 'assistant' && trim((string) ($message['content'] ?? '')) === '') {
                continue;
            }
            $plain[] = $message;
        }

        return $plain;
    }

    /**
     * Runs a reading tool right away; a writing one becomes a waiting proposal.
     *
     * @param  Closure(StreamEvent, array<string, mixed>): void  $emit
     * @return Action|null the proposal card, null when the tool already answered
     */
    private function handleToolCall(Conversation $conversation, ToolCall $call, bool $mayWrite, Closure $emit): ?array
    {
        $outcome = $this->tools->evaluate($call->name, $call->arguments, $mayWrite);
        if (is_string($outcome)) {
            $conversation->addToolResult($call->id, $outcome);
            $emit(StreamEvent::Tool, ['name' => $call->name]);

            return null;
        }
        $conversation->pending[$call->id] = ['name' => $call->name, 'arguments' => $call->arguments];

        return [
            'callId' => $call->id,
            'title' => $outcome->title,
            'detail' => $outcome->detail,
            'preview' => $outcome->preview,
            'status' => ActionStatus::Pending->value,
        ];
    }

    /**
     * Re-evaluates an accepted call (things may have changed since) and runs it.
     *
     * @param  list<string>  $changed  ids of notes the change affected – appended to
     * @return array{0:ActionStatus, 1:string} status and the message for the model
     */
    private function carryOut(string $name, string $arguments, bool $mayWrite, array &$changed): array
    {
        $outcome = $this->tools->evaluate($name, $arguments, $mayWrite);
        if (is_string($outcome)) {
            // No longer possible – the note is gone, for instance.
            return [ActionStatus::Failed, $outcome];
        }
        try {
            $result = ($outcome->run)();
            array_push($changed, ...$outcome->notes);

            return [ActionStatus::Applied, $result];
        } catch (Throwable $error) {
            return [ActionStatus::Failed, ToolRegistry::failure($error)];
        }
    }

    /** @return array<string, mixed> the model's answer in the chat API format, for the history */
    private function assistantMessage(ChatResult $result): array
    {
        $message = ['role' => 'assistant', 'content' => $result->content];
        if ($result->wantsTools()) {
            $message['tool_calls'] = array_map(fn (ToolCall $call): array => $call->toMessage(), $result->toolCalls);
        }

        return $message;
    }
}
