<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

final class TranscribeRequest extends FormRequest
{
    /** OpenAI accepts at most 25 MB (in kilobytes). */
    private const MAX_KILOBYTES = 25 * 1024;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES],
            'language' => ['nullable', 'string', 'max:5'],
        ];
    }

    public function audio(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }

    public function language(): string
    {
        return $this->string('language', 'de')->toString() ?: 'de';
    }
}
