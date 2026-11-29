<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\FileKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A small file in one request – an image the browser already scaled down, or a small attachment. */
final class StoreFileRequest extends FormRequest
{
    /** Kilobytes; larger files go through the chunked upload. */
    private const MAX_KILOBYTES = 20 * 1024;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES],
            'kind' => ['required', Rule::enum(FileKind::class)->only(FileKind::media())],
            'width' => ['nullable', 'integer', 'min:0'],
            'height' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->kind() === FileKind::Image && ! str_starts_with((string) $this->upload()->getMimeType(), 'image/')) {
                    $validator->errors()->add('file', __('Das ist kein Bild.'));
                }
            },
        ];
    }

    public function kind(): FileKind
    {
        return $this->enum('kind', FileKind::class) ?? FileKind::Attachment;
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
