<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Offline\OfflineChange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** What a device wrote offline, one entry per note – sent as JSON, so the types are strict. */
final class OfflineSyncRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'changes' => ['required', 'array', 'max:500'],
            'changes.*.id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{4,64}$/'],
            'changes.*.base' => ['required', 'integer:strict', 'min:0'],
            'changes.*.title' => ['present', 'nullable', 'string', 'max:500'],
            'changes.*.markdown' => ['present', 'nullable', 'string', 'max:4000000'],
            'changes.*.tags' => ['array'],
            'changes.*.tags.*' => ['string', 'max:64'],
            'changes.*.folderId' => ['nullable', 'string', 'max:64'],
            'changes.*.created' => ['boolean:strict'],
            'changes.*.changedAt' => ['nullable', 'integer:strict'],
        ];
    }

    /** @return list<OfflineChange> */
    public function changes(): array
    {
        return array_map(
            fn (array $change): OfflineChange => OfflineChange::fromValidated($change),
            array_values(Arr::array($this->validated(), 'changes')),
        );
    }
}
