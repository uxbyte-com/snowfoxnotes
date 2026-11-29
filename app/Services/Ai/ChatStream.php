<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Str;

/**
 * Collects the events of one streamed chat answer: the text, passed on piece
 * by piece, and the tool calls, which arrive in fragments keyed by index.
 */
final class ChatStream
{
    private string $content = '';

    /** @var array<int, array{id:string, name:string, arguments:string}> */
    private array $calls = [];

    /** @param  (callable(string): void)|null  $onDelta */
    public function __construct(private readonly mixed $onDelta = null) {}

    /** @param  array<string, mixed>  $event */
    public function add(array $event): void
    {
        $delta = $event['choices'][0]['delta'] ?? null;
        if (! is_array($delta)) {
            return;
        }
        $text = self::text($delta['content'] ?? null);
        if ($text !== '') {
            $this->content .= $text;
            if ($this->onDelta !== null) {
                ($this->onDelta)($text);
            }
        }
        foreach ($delta['tool_calls'] ?? [] as $call) {
            if (! is_array($call)) {
                continue;
            }
            $index = $this->slot($call);
            $this->calls[$index] ??= ['id' => '', 'name' => '', 'arguments' => ''];
            // The id comes once, with the first fragment.
            if ($this->calls[$index]['id'] === '') {
                $this->calls[$index]['id'] = (string) ($call['id'] ?? '');
            }
            $this->calls[$index]['name'] .= (string) ($call['function']['name'] ?? '');
            $arguments = $call['function']['arguments'] ?? '';
            // A few own servers hand the arguments over as an object rather than as JSON text.
            $this->calls[$index]['arguments'] .= is_array($arguments) ? (string) json_encode($arguments) : (string) $arguments;
        }
    }

    /** Text as a string – or, with some Mistral models, as a list of parts of which only the text ones count. */
    private static function text(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }
        if (! is_array($content)) {
            return '';
        }
        $text = '';
        foreach ($content as $part) {
            if (is_array($part) && ($part['type'] ?? null) === 'text' && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        return $text;
    }

    /**
     * Where a fragment belongs. OpenAI numbers the calls; Mistral and some own
     * servers send each call whole and without a number – a new id then means
     * a new call, a fragment without id continues the last one.
     *
     * @param  array<string, mixed>  $call
     */
    private function slot(array $call): int
    {
        if (isset($call['index'])) {
            return (int) $call['index'];
        }
        $last = $this->calls === [] ? null : max(array_keys($this->calls));
        $id = (string) ($call['id'] ?? '');
        if ($last === null) {
            return 0;
        }

        return $id !== '' && $this->calls[$last]['id'] !== '' && $this->calls[$last]['id'] !== $id ? $last + 1 : $last;
    }

    public function result(): ChatResult
    {
        $calls = $this->calls;
        ksort($calls);

        return new ChatResult(
            $this->content,
            // Some own servers leave the id out; the answer to the call needs one.
            array_values(array_map(fn (array $call): ToolCall => new ToolCall($call['id'] !== '' ? $call['id'] : Str::random(9), $call['name'], $call['arguments']), $calls)),
        );
    }
}
