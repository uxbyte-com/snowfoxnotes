<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A short job without memory – rephrasing, diagram, title. */
final class AssistantQuickRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'messages' => ['required', 'array', 'max:10'],
            'messages.*.role' => ['required', 'in:system,user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:60000'],
            'json' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<array{role:string, content:string}> */
    public function chatMessages(): array
    {
        /** @var list<array{role:string, content:string}> */
        return array_values($this->validated('messages'));
    }
}
