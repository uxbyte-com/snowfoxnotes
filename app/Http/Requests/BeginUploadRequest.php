<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\FileKind;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Announces a file that follows in chunks. */
final class BeginUploadRequest extends FormRequest
{
    /** Update packages are installed by admins only. */
    public function authorize(): bool
    {
        // Runs before validation – the kind may still be missing or unknown here.
        return $this->enum('kind', FileKind::class) !== FileKind::Update || (bool) $this->user()?->isAdmin();
    }

    protected function failedAuthorization(): never
    {
        throw new AuthorizationException(__('Updates spielt nur ein Admin ein.'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(FileKind::class)],
            'name' => ['required', 'string', 'max:200'],
            'mime' => ['nullable', 'string', 'max:120'],
            'size' => ['required', 'integer', 'min:1'],
            'id' => ['nullable', 'string', 'max:64'],
        ];
    }

    /** The validated kind – `kind` is required, so it is always there. */
    public function kind(): FileKind
    {
        return FileKind::from($this->string('kind')->toString());
    }
}
