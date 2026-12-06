<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiProvider;
use App\Exceptions\AiRequestFailed;
use App\Settings\InstanceSettings;
use App\Support\Network\OutboundAddress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Talks to OpenAI, Mistral or an own server – all three speak the OpenAI
 * interface (`/chat/completions`, `/audio/transcriptions`, `/models`), so one
 * client serves them. Which one answers is chosen in Settings → AI-Assistant.
 *
 * Keys lie encrypted on the server and never leave it – the browser only
 * learns whether the AI-Assistant is on. The browser never calls the service itself:
 * the server asks, runs the AI-Assistant's tools and passes the text on piece by
 * piece.
 */
final readonly class AiClient
{
    public function __construct(private InstanceSettings $settings) {}

    /**
     * One streamed chat request to the chosen service.
     *
     * `$onDelta` receives every piece of text as soon as it arrives. Returned
     * is the whole text with the tool calls the model asks for.
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools  function definitions (name, description, parameters)
     * @param  (callable(string): void)|null  $onDelta
     */
    public function chat(array $messages, array $tools = [], ?callable $onDelta = null, bool $json = false, ?int $maxTokens = null): ChatResult
    {
        $provider = $this->chatProvider();

        return $this->chatWith($provider, (string) $this->settings->chatModel(), $messages, $tools, $onDelta, $json, $maxTokens);
    }

    /**
     * One request to a given service and model, without tools – for work that
     * does not follow the AI-Assistant's choice (App\Services\Notes\Keywords).
     *
     * @param  list<array<string, mixed>>  $messages
     */
    public function complete(AiProvider $provider, string $model, array $messages, bool $json = false, ?int $maxTokens = null): ChatResult
    {
        return $this->chatWith($provider, $model, $messages, [], null, $json, $maxTokens);
    }

    /** Whether the chosen model turned the tools down before – asked again after a day, a newer model may know them. */
    public function refusesTools(): bool
    {
        return Cache::has($this->noToolsKey());
    }

    public function rememberRefusedTools(): void
    {
        Cache::put($this->noToolsKey(), true, now()->addDay());
    }

    /**
     * Whether a failed request failed because the model knows no tools – small
     * models on an own server often do (Ollama: "… does not support tools").
     */
    public static function refusedTools(AiRequestFailed $failure): bool
    {
        return in_array($failure->providerStatus, [400, 422], true)
            && preg_match('/\btools?\b|function[ _-]?call|tool[ _-]?choice/i', $failure->getMessage()) === 1;
    }

    private function noToolsKey(): string
    {
        return 'ai:no-tools:'.sha1($this->settings->chatProvider()?->value.'|'.$this->settings->chatModel().'|'.$this->settings->localUrl());
    }

    /** A short trial call – tells whether address, key and model work. */
    public function testChat(): void
    {
        $this->chat([['role' => 'user', 'content' => 'Antworte nur mit: ok']], maxTokens: 16);
    }

    public function transcribe(UploadedFile $audio, string $language = 'de'): string
    {
        $provider = $this->settings->transcribeProvider() ?? throw new AiRequestFailed(__('Das Diktat ist ausgeschaltet.'), AiProvider::Openai);
        $response = $this->send($provider, fn (PendingRequest $request) => $request
            ->timeout((int) config('services.ai.transcribe_timeout'))
            ->attach('file', (string) file_get_contents((string) $audio->getRealPath()), $audio->getClientOriginalName() ?: 'aufnahme.webm')
            ->post('/audio/transcriptions', [
                'model' => (string) $this->settings->transcribeModel(),
                'language' => $language,
                'response_format' => 'json',
            ]));
        if (! $response->successful()) {
            throw $this->failure($provider, $response);
        }

        return trim((string) $response->json('text', ''));
    }

    /**
     * The models the service offers – for the suggestions in the settings. Asking
     * costs nothing and also tells whether address and key are right.
     *
     * @return list<string>
     */
    public function models(AiProvider $provider): array
    {
        $response = $this->send($provider, fn (PendingRequest $request) => $request->get('/models'));
        if (! $response->successful()) {
            throw $this->failure($provider, $response);
        }
        $ids = [];
        foreach ((array) $response->json('data', []) as $model) {
            $id = is_array($model) ? ($model['id'] ?? null) : null;
            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }
        sort($ids);

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @param  (callable(string): void)|null  $onDelta
     */
    private function chatWith(AiProvider $provider, string $model, array $messages, array $tools, ?callable $onDelta, bool $json, ?int $maxTokens): ChatResult
    {
        $body = array_filter([
            'model' => $model,
            'messages' => $messages,
            'stream' => true,
            'tools' => $tools === [] ? null : array_map(fn (array $tool): array => ['type' => 'function', 'function' => $tool], $tools),
            'response_format' => $json ? ['type' => 'json_object'] : null,
            $provider->tokenLimitField() => $maxTokens,
        ], fn (mixed $value): bool => $value !== null);

        $stream = new ChatStream($onDelta);
        $sink = new SseSink($stream->add(...));
        $response = $this->send($provider, fn (PendingRequest $request) => $request
            ->timeout((int) config('services.ai.chat_timeout'))
            ->withOptions(['sink' => $sink])
            ->post('/chat/completions', $body));
        if ($response->failed()) {
            throw $this->failure($provider, $response, $model);
        }
        if (! $sink->wasWritten()) {
            $sink->consume($response->body());
        }
        $sink->finish();

        return $stream->result();
    }

    private function chatProvider(): AiProvider
    {
        return $this->settings->chatProvider() ?? throw new AiRequestFailed(__('Der AI-Assistant ist ausgeschaltet. Ein Admin schaltet ihn in den Einstellungen unter „AI-Assistant“ ein.'), AiProvider::Openai);
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function send(AiProvider $provider, callable $call): Response
    {
        $url = $this->settings->baseUrl($provider)
            ?? throw new AiRequestFailed(__('Für den eigenen Server ist noch keine Adresse eingetragen.'), $provider);
        $key = $this->settings->secret($provider);
        if ($key === null && $provider->needsKey()) {
            throw AiRequestFailed::missingKey($provider);
        }
        $request = Http::baseUrl($url)->acceptJson()->timeout((int) config('services.ai.timeout'));
        // An own server is an address someone entered – it is checked and the request pinned to it.
        if ($provider === AiProvider::Local) {
            $request = $request->withOptions(OutboundAddress::options($url, OutboundAddress::privateNetworksAllowed()));
        }
        if ($key !== null) {
            $request = $request->withToken($key);
        }
        try {
            return $call($request);
        } catch (ConnectionException $exception) {
            throw AiRequestFailed::unreachable($provider, $exception->getMessage());
        }
    }

    private function failure(AiProvider $provider, Response $response, ?string $model = null): AiRequestFailed
    {
        $status = $response->status();
        $detail = $response->json('error.message') ?? $response->json('message') ?? $response->json('error');
        $name = $provider->label();
        $message = match (true) {
            $status === 401 || $status === 403 => __(':provider lehnt den Schlüssel ab.', ['provider' => $name]),
            $status === 402 => __('Das Guthaben bei :provider ist aufgebraucht.', ['provider' => $name]),
            $status === 429 => __(':provider bremst gerade – zu viele Anfragen oder das Guthaben ist aufgebraucht. Gleich noch einmal versuchen.', ['provider' => $name]),
            $status === 404 && $model !== null => __(':provider kennt das Modell „:model“ nicht. Ein Admin wählt in den Einstellungen unter „AI-Assistant“ ein anderes.', ['provider' => $name, 'model' => $model]),
            is_string($detail) && $detail !== '' => __(':provider antwortete mit Fehler :status: :detail', ['provider' => $name, 'status' => $status, 'detail' => $detail]),
            default => __(':provider antwortete mit Fehler :status.', ['provider' => $name, 'status' => $status]),
        };

        return new AiRequestFailed($message, $provider, $status);
    }
}
