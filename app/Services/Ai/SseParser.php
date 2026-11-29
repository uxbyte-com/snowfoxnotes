<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Reads Server-Sent Events piece by piece: one `data: {...}` line per event,
 * `[DONE]` at the end. Text arrives in arbitrary chunks, so an incomplete
 * line waits for the next one.
 */
final class SseParser
{
    private string $buffer = '';

    /**
     * @return list<array<string, mixed>> the events whose lines are now complete
     */
    public function push(string $chunk): array
    {
        $this->buffer .= $chunk;
        $events = [];
        while (($newline = strpos($this->buffer, "\n")) !== false) {
            $event = self::parse(substr($this->buffer, 0, $newline));
            $this->buffer = substr($this->buffer, $newline + 1);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * The stream ended: a last line without a newline still counts.
     *
     * @return list<array<string, mixed>>
     */
    public function finish(): array
    {
        $event = self::parse($this->buffer);
        $this->buffer = '';

        return $event === null ? [] : [$event];
    }

    /** @return array<string, mixed>|null */
    private static function parse(string $line): ?array
    {
        $line = trim($line);
        if (! str_starts_with($line, 'data:')) {
            return null;
        }
        $data = trim(substr($line, 5));
        if ($data === '' || $data === '[DONE]') {
            return null;
        }
        $event = json_decode($data, true);

        return is_array($event) ? $event : null;
    }
}
