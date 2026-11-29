<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A response that sends one JSON object per line while it is being produced.
 * Every line is flushed through the output buffers so it reaches the browser
 * at once.
 */
final class NdjsonStream
{
    /** @param  Closure(Closure(array<string, mixed>): void): void  $producer  receives the function that sends one event */
    public static function response(Closure $producer): StreamedResponse
    {
        return new StreamedResponse(function () use ($producer): void {
            @set_time_limit(0);
            StreamWriter::open();
            $producer(function (array $event): void {
                StreamWriter::write(json_encode($event, JSON_UNESCAPED_UNICODE)."\n");
            });
        }, 200, [
            'Content-Type' => 'application/x-ndjson; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
