<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** A function call the model asks for; `arguments` is the JSON string as the model wrote it. */
final readonly class ToolCall
{
    public function __construct(
        public string $id,
        public string $name,
        public string $arguments,
    ) {}

    /** @return array{id:string, type:'function', function:array{name:string, arguments:string}} as the chat API expects it back */
    public function toMessage(): array
    {
        return ['id' => $this->id, 'type' => 'function', 'function' => ['name' => $this->name, 'arguments' => $this->arguments]];
    }
}
