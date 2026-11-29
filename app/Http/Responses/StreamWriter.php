<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Support\Facades\App;

/** Output for streamed responses: every piece is pushed through to the client at once. */
final class StreamWriter
{
    /**
     * Ends all output buffers before the first byte. Web hosts often stack
     * several (php.ini `output_buffering`, compression); `ob_flush` only empties
     * the top one, so the rest would collect in the buffers below – a backup
     * of gigabytes in memory, assistant text all at the end.
     *
     * Tests capture the stream in a buffer of their own, which must stay.
     */
    public static function open(): void
    {
        if (App::runningUnitTests()) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
    }

    public static function write(string $text): void
    {
        echo $text;
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
