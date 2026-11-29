<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** One round with the assistant: a message, decisions on proposals, or a reset. */
final class AssistantChatRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:20000'],
            'decisions' => ['nullable', 'array'],
            'decisions.*' => ['boolean'],
            'noteId' => ['nullable', 'string', 'max:64'],
            // With a PDF open: the page in view.
            'page' => ['nullable', 'integer', 'min:1'],
            'reset' => ['nullable', 'boolean'],
        ];
    }

    public function message(): string
    {
        return trim($this->string('message')->toString());
    }

    /** @return array<string, bool>|null */
    public function decisions(): ?array
    {
        $decisions = $this->validated('decisions');

        return is_array($decisions) ? array_map(fn (mixed $accepted): bool => (bool) $accepted, $decisions) : null;
    }

    public function noteId(): ?string
    {
        return $this->filled('noteId') ? $this->string('noteId')->toString() : null;
    }

    public function page(): ?int
    {
        return $this->filled('page') ? $this->integer('page') : null;
    }
}
