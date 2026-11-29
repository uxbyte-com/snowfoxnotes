<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Pages a browser read from a PDF – a few at a time, so they fit the request limits of shared hosting. */
final class PdfPagesRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $pages = (int) config('notes.ocr.max_pages');

        return [
            'pages' => ['present', 'array', 'max:'.config('notes.ocr.pages_per_request')],
            'pages.*.page' => ['required', 'integer', 'min:1', 'max:'.$pages],
            'pages.*.text' => ['nullable', 'string', 'max:'.config('notes.ocr.max_page_chars')],
            'total' => ['nullable', 'integer', 'min:1', 'max:'.$pages],
            'last' => ['boolean'],
            'unreadable' => ['boolean'],
        ];
    }
}
