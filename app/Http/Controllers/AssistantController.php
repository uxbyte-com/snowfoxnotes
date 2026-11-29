<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StreamEvent;
use App\Exceptions\AiRequestFailed;
use App\Http\Requests\AssistantChatRequest;
use App\Http\Requests\AssistantQuickRequest;
use App\Http\Requests\TranscribeRequest;
use App\Http\Responses\NdjsonStream;
use App\Http\Responses\StreamWriter;
use App\Services\Ai\AiClient;
use App\Services\Assistant\AssistantRunner;
use App\Services\Assistant\ConversationStore;
use App\Settings\InstanceSettings;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The assistant: conversation with tools, short jobs, dictation.
 *
 * The loop runs on the server. The browser sends a message or its decisions
 * on proposed changes and gets JSON back line by line: pieces of text,
 * proposals, feedback.
 */
final class AssistantController extends Controller
{
    /** Marks an error inside the quick stream, on its own (protocol with resources/js/lib/assistant-client.ts). */
    private const QUICK_ERROR_MARKER = "\u{0000}FEHLER:";

    /** Longer than any round with the tools can take; released at the end anyway. */
    private const LOCK_SECONDS = 600;

    public function __construct(
        private readonly AiClient $ai,
        private readonly InstanceSettings $settings,
        private readonly ConversationStore $conversations,
    ) {}

    public function chat(AssistantChatRequest $request, AssistantRunner $runner): StreamedResponse|JsonResponse
    {
        $userId = (int) $request->user()?->getAuthIdentifier();
        if ($request->boolean('reset')) {
            $this->conversations->forget($userId);

            return response()->json(['ok' => true]);
        }
        if (! $this->settings->assistantOn()) {
            return self::noKey();
        }
        // Readers ask and read – the assistant changes nothing for them.
        $mayWrite = (bool) $request->user()?->canWrite();

        return NdjsonStream::response(function (Closure $send) use ($request, $runner, $userId, $mayWrite): void {
            $emit = fn (StreamEvent $type, array $data) => $send(['type' => $type->value, ...$data]);
            // One round per account at a time: two tabs or a double tap would otherwise both find the
            // same proposal pending and carry it out twice – and the later save would drop the other's history.
            $lock = Cache::lock('assistant:'.$userId, self::LOCK_SECONDS);
            if (! $lock->get()) {
                $emit(StreamEvent::Error, ['message' => __('Der AI-Assistant arbeitet noch an der vorigen Antwort – einen Moment, dann noch einmal.')]);
                $emit(StreamEvent::Done, []);

                return;
            }
            // "Abbrechen" in the browser can end the script without `finally` – shutdown functions still run.
            // release() frees only this owner's lock, so the second call after a normal end does nothing.
            register_shutdown_function(static fn () => $lock->release());
            $conversation = $this->conversations->load($userId);
            try {
                $decisions = $request->decisions();
                if ($decisions !== null) {
                    if (! $runner->decide($conversation, $decisions, $mayWrite, $emit)) {
                        return;
                    }
                } elseif ($request->message() !== '') {
                    $conversation->expirePending();
                    $conversation->addUserMessage($request->message());
                }
                $runner->answer($conversation, $request->noteId(), $request->page(), $mayWrite, $emit);
            } catch (Throwable $error) {
                $conversation->addError($error->getMessage());
                $emit(StreamEvent::Error, ['message' => $error->getMessage()]);
            } finally {
                $this->conversations->save($userId, $conversation);
                $lock->release();
                $emit(StreamEvent::Done, []);
            }
        });
    }

    /** The answer streams as plain text. */
    public function quick(AssistantQuickRequest $request): StreamedResponse|JsonResponse
    {
        if (! $this->settings->assistantOn()) {
            return self::noKey();
        }

        return new StreamedResponse(function () use ($request): void {
            StreamWriter::open();
            try {
                $this->ai->chat($request->chatMessages(), onDelta: StreamWriter::write(...), json: $request->boolean('json'));
            } catch (Throwable $error) {
                StreamWriter::write(self::QUICK_ERROR_MARKER.$error->getMessage());
            }
        }, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    /** Speech to text – the recording goes via the server to the dictation service. */
    public function transcribe(TranscribeRequest $request): JsonResponse
    {
        if (! $this->settings->dictationOn()) {
            return response()->json(['error' => __('Das Diktat ist ausgeschaltet.')], 422);
        }
        try {
            return response()->json(['text' => $this->ai->transcribe($request->audio(), $request->language())]);
        } catch (AiRequestFailed $failure) {
            return response()->json(['error' => $failure->getMessage()], 422);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['error' => $error->getMessage()], 422);
        }
    }

    private static function noKey(): JsonResponse
    {
        return response()->json(['error' => __('Der AI-Assistant ist ausgeschaltet. Ein Admin schaltet ihn in den Einstellungen unter „AI-Assistant“ ein.')], 422);
    }
}
