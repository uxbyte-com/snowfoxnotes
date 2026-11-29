<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Closure;
use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * The response body of a streamed chat request, read while it is written.
 *
 * Guzzle writes the body into this sink chunk by chunk – with curl as well as
 * with PHP streams, so the text reaches the browser live even where the web
 * host disables `allow_url_fopen` (Guzzle's `stream` option needs it). The
 * bytes are kept too, so an error answer can still be read as a whole.
 */
final class SseSink implements StreamInterface
{
    use StreamDecoratorTrait;

    /** The decorated buffer (the trait expects this property). */
    private StreamInterface $stream;

    private readonly SseParser $parser;

    private bool $written = false;

    /** @param  Closure(array<string, mixed>): void  $onEvent */
    public function __construct(private readonly Closure $onEvent)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'r+'));
        $this->parser = new SseParser;
    }

    public function write(string $string): int
    {
        $this->written = true;
        $this->dispatch($this->parser->push($string));

        return $this->stream->write($string);
    }

    /** Whether the HTTP client wrote into the sink at all – a faked client hands over a finished body instead. */
    public function wasWritten(): bool
    {
        return $this->written;
    }

    /** Feeds a body that arrived in one piece (see `wasWritten`). */
    public function consume(string $body): void
    {
        $this->dispatch($this->parser->push($body));
    }

    public function finish(): void
    {
        $this->dispatch($this->parser->finish());
    }

    /** @param  list<array<string, mixed>>  $events */
    private function dispatch(array $events): void
    {
        foreach ($events as $event) {
            ($this->onEvent)($event);
        }
    }
}
