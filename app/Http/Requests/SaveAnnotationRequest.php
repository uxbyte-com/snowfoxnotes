<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SaveAnnotationRequest extends FormRequest
{
    /** A rough upper bound so nobody fills the table with one page. */
    public const MAX_BYTES = 4 * 1024 * 1024;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'strokes' => ['present', 'array', 'max:5000'],
            'strokes.*.points' => ['required', 'array'],
            'comments' => ['present', 'array', 'max:500'],
            'comments.*.text' => ['present', 'nullable', 'string', 'max:10000'],
        ];
    }

    /** @return list<mixed> */
    public function strokes(): array
    {
        return array_values((array) $this->input('strokes', []));
    }

    /** @return list<mixed> */
    public function comments(): array
    {
        return array_values((array) $this->input('comments', []));
    }

    public function isTooLarge(): bool
    {
        return strlen((string) json_encode($this->validated())) > self::MAX_BYTES;
    }
}
