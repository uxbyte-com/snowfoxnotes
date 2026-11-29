<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** The complete answer of one chat request: its text and the tools it wants called. */
final readonly class ChatResult
{
    /** @param  list<ToolCall>  $toolCalls */
    public function __construct(
        public string $content,
        public array $toolCalls = [],
    ) {}

    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }
}
