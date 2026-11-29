<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Enums\SettingKey;
use App\Exceptions\AiRequestFailed;
use App\Livewire\NoteEditor;
use App\Models\Note;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Notes\Notes;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** A streamed chat answer as Server-Sent Events, one `data:` line per chunk – the same for every service. */
function chatStream(array ...$deltas): string
{
    $lines = array_map(fn (array $delta): string => 'data: '.json_encode(['choices' => [['delta' => $delta]]]), $deltas);

    return implode("\n\n", [...$lines, 'data: [DONE]'])."\n\n";
}

function useService(AiProvider $provider, ?string $key = 'test-key'): InstanceSettings
{
    $settings = app(InstanceSettings::class);
    if ($key !== null) {
        $settings->setSecret($provider, $key);
    }
    $settings->setChatProvider($provider);
    // OpenAI comes without a model of its own – the admin picks one.
    if ($provider === AiProvider::Openai) {
        $settings->setChatModel('gpt-test');
    }

    return $settings;
}

beforeEach(function (): void {
    $this->signIn();
});

it('starts switched off – no AI for anyone, admins included', function (): void {
    $settings = app(InstanceSettings::class);

    expect($settings->assistantOn())->toBeFalse()
        ->and($settings->dictationOn())->toBeFalse()
        ->and(auth()->user()?->can('ai'))->toBeFalse();
    $this->post(route('assistant.chat'), ['message' => 'Hallo'])->assertForbidden();
    $this->get('/')->assertSee('data-ai="0"', false);
});

it('comes on once a service with a key is chosen', function (): void {
    useService(AiProvider::Mistral);

    expect(auth()->user()?->can('ai'))->toBeTrue()
        ->and(app(InstanceSettings::class)->chatModel())->toBe('mistral-medium-latest');
    $this->get('/')->assertSee('data-ai="1"', false);
});

it('stays off for an account that may not use AI', function (): void {
    useService(AiProvider::Openai);
    $this->signIn(User::factory()->writer()->withoutAi()->create());

    expect(auth()->user()?->can('ai'))->toBeFalse();
});

it('streams text pieces from OpenAI and collects them into one answer', function (): void {
    useService(AiProvider::Openai);
    Http::fake(['api.openai.com/v1/chat/completions' => Http::response(chatStream(['content' => 'Hal'], ['content' => 'lo']))]);

    $pieces = [];
    $result = app(AiClient::class)->chat([['role' => 'user', 'content' => 'Hi']], onDelta: function (string $piece) use (&$pieces): void {
        $pieces[] = $piece;
    }, maxTokens: 50);

    expect($pieces)->toBe(['Hal', 'lo'])->and($result->content)->toBe('Hallo');
    Http::assertSent(fn (Request $request): bool => $request['model'] === 'gpt-test'
        && $request['max_completion_tokens'] === 50
        && ! isset($request['max_tokens'])
        && $request->hasHeader('Authorization', 'Bearer test-key'));
});

it('sends Mistral the token limit under its own name', function (): void {
    useService(AiProvider::Mistral);
    Http::fake(['api.mistral.ai/v1/chat/completions' => Http::response(chatStream(['content' => 'ok']))]);

    app(AiClient::class)->testChat();

    Http::assertSent(fn (Request $request): bool => $request['max_tokens'] === 16 && ! isset($request['max_completion_tokens']));
});

it('talks to an own server without a key', function (): void {
    $settings = useService(AiProvider::Local, key: null);
    $settings->setLocalUrl('http://localhost:11434/v1/');
    $settings->setChatModel('llama3.1');
    Http::fake(['localhost:11434/v1/chat/completions' => Http::response(chatStream(['content' => 'Hallo']))]);

    expect($settings->assistantOn())->toBeTrue()
        ->and(app(AiClient::class)->chat([['role' => 'user', 'content' => 'Hi']])->content)->toBe('Hallo');
    Http::assertSent(fn (Request $request): bool => $request['model'] === 'llama3.1' && ! $request->hasHeader('Authorization'));
});

it('needs an address and a model before an own server counts as on', function (): void {
    $settings = useService(AiProvider::Local, key: null);
    expect($settings->assistantOn())->toBeFalse();

    $settings->setLocalUrl('http://localhost:11434/v1');
    expect($settings->assistantOn())->toBeFalse();

    $settings->setChatModel('qwen3');
    expect($settings->assistantOn())->toBeTrue();
});

it('stays off with OpenAI until a model is chosen – OpenAI names change too often for one built in', function (): void {
    $settings = app(InstanceSettings::class);
    $settings->setSecret(AiProvider::Openai, 'key');
    $settings->setChatProvider(AiProvider::Openai);

    expect($settings->chatModel())->toBeNull()
        ->and($settings->assistantOn())->toBeFalse();

    $settings->setChatModel('gpt-whatever-is-current');
    expect($settings->assistantOn())->toBeTrue();
});

it('forgets the model when the service changes – it was meant for the old one', function (): void {
    $settings = useService(AiProvider::Openai);
    $settings->setChatModel('gpt-6-astra');

    $settings->setChatProvider(AiProvider::Mistral);

    expect($settings->chatModel())->toBe('mistral-medium-latest');
});

it('puts streamed tool call fragments back together', function (): void {
    useService(AiProvider::Openai);
    Http::fake(['api.openai.com/*' => Http::response(chatStream(
        ['tool_calls' => [['index' => 0, 'id' => 'call_1', 'function' => ['name' => 'listLabels', 'arguments' => '{"a"']]]],
        ['tool_calls' => [['index' => 0, 'function' => ['arguments' => ':1}']]]],
    ))]);

    $call = app(AiClient::class)->chat([['role' => 'user', 'content' => 'Labels?']])->toolCalls[0];

    expect($call->id)->toBe('call_1')->and($call->name)->toBe('listLabels')->and($call->arguments)->toBe('{"a":1}');
});

it('keeps whole tool calls without a number apart, as Mistral sends them', function (): void {
    useService(AiProvider::Mistral);
    Http::fake(['api.mistral.ai/*' => Http::response(chatStream(
        ['tool_calls' => [['id' => 'abc123def', 'function' => ['name' => 'listLabels', 'arguments' => '{}']]]],
        ['tool_calls' => [['id' => 'xyz789ghi', 'function' => ['name' => 'listFolders', 'arguments' => ['depth' => 1]]]]],
    ))]);

    $calls = app(AiClient::class)->chat([['role' => 'user', 'content' => 'Was gibt es?']])->toolCalls;

    expect(array_map(fn ($call) => $call->name, $calls))->toBe(['listLabels', 'listFolders'])
        ->and($calls[1]->arguments)->toBe('{"depth":1}');
});

it('gives an own server\'s call an id when it sends none', function (): void {
    $settings = useService(AiProvider::Local, key: null);
    $settings->setLocalUrl('http://localhost:1234/v1');
    $settings->setChatModel('local');
    Http::fake(['localhost:1234/*' => Http::response(chatStream(['tool_calls' => [['function' => ['name' => 'listLabels', 'arguments' => '{}']]]]))]);

    $call = app(AiClient::class)->chat([['role' => 'user', 'content' => 'Labels?']])->toolCalls[0];

    expect($call->id)->toMatch('/^[A-Za-z0-9]{9}$/');
});

it('reads text that comes as a list of parts', function (): void {
    useService(AiProvider::Mistral);
    Http::fake(['api.mistral.ai/*' => Http::response(chatStream(['content' => [['type' => 'thinking', 'thinking' => []], ['type' => 'text', 'text' => 'Fertig']]]))]);

    expect(app(AiClient::class)->chat([['role' => 'user', 'content' => 'Hi']])->content)->toBe('Fertig');
});

it('names the service in its error messages', function (AiProvider $provider, int $status, string $message): void {
    useService($provider);
    Http::fake(['*' => Http::response(['error' => ['message' => 'nope']], $status)]);

    expect(fn () => app(AiClient::class)->testChat())->toThrow(AiRequestFailed::class, $message);
})->with([
    'rejected key' => [AiProvider::Openai, 401, 'OpenAI lehnt den Schlüssel ab.'],
    'no credit' => [AiProvider::Mistral, 402, 'Das Guthaben bei Mistral ist aufgebraucht.'],
    'unknown model' => [AiProvider::Openai, 404, 'OpenAI kennt das Modell „gpt-test“ nicht.'],
    'other' => [AiProvider::Mistral, 500, 'Mistral antwortete mit Fehler 500: nope'],
]);

it('lists the models a service offers', function (): void {
    app(InstanceSettings::class)->setSecret(AiProvider::Openai, 'test-key');
    Http::fake(['api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-6-astra'], ['id' => 'gpt-6.1-terra'], ['id' => 'gpt-6-astra']]])]);

    expect(app(AiClient::class)->models(AiProvider::Openai))->toBe(['gpt-6-astra', 'gpt-6.1-terra']);
});

it('runs a reading tool and answers in the chat stream', function (): void {
    useService(AiProvider::Mistral);
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(chatStream(['tool_calls' => [['index' => 0, 'id' => 'call_1', 'function' => ['name' => 'listLabels', 'arguments' => '{}']]]]))
        ->push(chatStream(['content' => 'Keine Labels.']))]);

    $body = $this->post(route('assistant.chat'), ['message' => 'Welche Labels gibt es?'])->assertOk()->streamedContent();
    $types = array_column(array_map(fn (string $line) => json_decode($line, true), array_filter(explode("\n", $body))), 'type');

    expect($types)->toBe(['start', 'tool', 'start', 'delta', 'done']);
});

it('waits for a decision before a writing tool changes anything, and marks what it wrote', function (): void {
    useService(AiProvider::Openai);
    Http::fake(['api.openai.com/*' => Http::sequence()
        ->push(chatStream(['tool_calls' => [['index' => 0, 'id' => 'call_1', 'function' => ['name' => 'createNote', 'arguments' => '{"title":"Einkauf","markdown":"- Milch"}']]]]))
        ->push(chatStream(['content' => 'Angelegt.']))]);

    $first = $this->post(route('assistant.chat'), ['message' => 'Leg eine Notiz an'])->streamedContent();
    expect($first)->toContain('"type":"proposal"')->toContain('"type":"await"')
        ->and(Note::where('title', 'Einkauf')->exists())->toBeFalse();

    $second = $this->post(route('assistant.chat'), ['decisions' => ['call_1' => true]])->streamedContent();
    expect($second)->toContain('"status":"applied"')
        ->and(Note::where('title', 'Einkauf')->first()?->ai_text_at)->not->toBeNull();
});

it('transcribes dictation through the chosen service', function (AiProvider $provider, string $host, string $model): void {
    $settings = app(InstanceSettings::class);
    $settings->setSecret($provider, 'dictation-key');
    $settings->setTranscribeProvider($provider);
    if ($provider === AiProvider::Openai) {
        $settings->setTranscribeModel('gpt-test-transcribe');
    }
    Http::fake([$host.'/v1/audio/transcriptions' => Http::response(['text' => ' Hallo Welt '])]);

    $text = app(AiClient::class)->transcribe(UploadedFile::fake()->create('aufnahme.webm', 10, 'audio/webm'));

    expect($settings->dictationOn())->toBeTrue()->and($text)->toBe('Hallo Welt');
    Http::assertSent(fn (Request $request): bool => str_contains($request->body(), $model));
})->with([
    'OpenAI' => [AiProvider::Openai, 'api.openai.com', 'gpt-test-transcribe'],
    'Mistral' => [AiProvider::Mistral, 'api.mistral.ai', 'voxtral-mini-latest'],
]);

it('refuses dictation while it is off', function (): void {
    useService(AiProvider::Mistral);

    $this->post(route('assistant.transcribe'), ['file' => UploadedFile::fake()->create('aufnahme.webm', 10, 'audio/webm')])
        ->assertStatus(422)
        ->assertJson(['error' => 'Das Diktat ist ausgeschaltet.']);
});

it('marks a note once, and only someone who may change it', function (): void {
    $note = app(Notes::class)->create(null, 'Plan', 'Text');

    app(Notes::class)->markAiText($note);
    $first = $note->fresh()?->ai_text_at;
    $this->travel(5)->minutes();
    app(Notes::class)->markAiText($note->fresh() ?? $note);

    expect($first)->not->toBeNull()
        ->and($note->fresh()?->ai_text_at?->equalTo($first))->toBeTrue()
        ->and($note->fresh()?->revision)->toBe($note->revision);
});

it('lets the editor mark text it took over from the AI-Assistant', function (): void {
    useService(AiProvider::Mistral);
    $note = app(Notes::class)->create(null, 'Plan', 'Text');

    Livewire\Livewire::test(NoteEditor::class, ['note' => $note->id])->call('markAiText');

    expect($note->fresh()?->ai_text_at)->not->toBeNull();
});

it('takes away the DeepSeek key and keeps dictation running', function (): void {
    $settings = app(InstanceSettings::class);
    $settings->put(SettingKey::AiModel, 'deepseek-v4-flash');
    DB::table('app_settings')->insert(['key' => 'secret_deepseek', 'value' => 'encrypted']);
    $settings->setSecret(AiProvider::Openai, 'openai-key');

    $migration = require database_path('migrations/2026_11_08_000001_choose_ai_services.php');
    $migration->up();
    app()->forgetInstance(InstanceSettings::class);
    $settings = app(InstanceSettings::class);

    expect(DB::table('app_settings')->where('key', 'secret_deepseek')->exists())->toBeFalse()
        ->and($settings->get(SettingKey::AiModel))->toBeNull()
        ->and($settings->assistantOn())->toBeFalse()
        ->and($settings->transcribeProvider())->toBe(AiProvider::Openai);
});

it('asks again without tools when the model knows none, and says so', function (): void {
    $settings = useService(AiProvider::Local, key: null);
    $settings->setLocalUrl('http://localhost:11434/v1');
    $settings->setChatModel('gemma:2b');
    Http::fake(['localhost:11434/*' => Http::sequence()
        ->push(['error' => ['message' => 'registry.ollama.ai/library/gemma:2b does not support tools']], 400)
        ->push(chatStream(['content' => 'Die offene Notiz ist leer.']))
        ->push(chatStream(['content' => 'Immer noch leer.']))]);

    $first = $this->post(route('assistant.chat'), ['message' => 'Was steht hier?'])->assertOk()->streamedContent();
    expect($first)->toContain('Dieses Modell kann keine Werkzeuge')->toContain('Die offene Notiz ist leer.')->not->toContain('"type":"error"');

    // Remembered: the next question goes without tools right away.
    $this->post(route('assistant.chat'), ['message' => 'Und jetzt?'])->assertOk()->streamedContent();
    $requests = Http::recorded()->map(fn (array $pair) => $pair[0]);
    expect($requests)->toHaveCount(3)
        ->and($requests[0]['tools'] ?? null)->not->toBeNull()
        ->and($requests[1]['tools'] ?? null)->toBeNull()
        ->and($requests[2]['tools'] ?? null)->toBeNull();
});

it('still reports other errors of an own server as they are', function (): void {
    $settings = useService(AiProvider::Local, key: null);
    $settings->setLocalUrl('http://localhost:11434/v1');
    $settings->setChatModel('llama3.1');
    Http::fake(['localhost:11434/*' => Http::response(['error' => ['message' => 'model "llama3.1" not found, try pulling it first']], 404)]);

    expect($this->post(route('assistant.chat'), ['message' => 'Hallo'])->streamedContent())->toContain('"type":"error"');
});
