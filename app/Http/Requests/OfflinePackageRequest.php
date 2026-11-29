<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Which notes a device wants for the road. */
final class OfflinePackageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notes' => ['array', 'max:5000'],
            'notes.*' => ['string', 'max:64'],
            'folders' => ['array', 'max:1000'],
            'folders.*' => ['string', 'max:64'],
            // Everything offline: every note, including those added later.
            'all' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<string> */
    public function noteIds(): array
    {
        return array_values($this->validated('notes', []));
    }

    /** @return list<string> */
    public function folderIds(): array
    {
        return array_values($this->validated('folders', []));
    }
}
