<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Note;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/** Several notes given as `?ids=a,b,c` – for export and print. */
final class NoteSelectionRequest extends FormRequest
{
    /**
     * Not `required`: these are plain browser GETs, where a failed rule would
     * redirect back. Without notes the controller answers 404 instead.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['nullable', 'string']];
    }

    /**
     * The notes in the order they were chosen (trashed ones included).
     *
     * @return Collection<int, Note>
     */
    public function notes(): Collection
    {
        $ids = array_values(array_filter(explode(',', $this->string('ids')->toString())));
        $notes = Note::withTrashed()->with('labels')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (string $id): ?Note => $notes->get($id))->filter()->values();
    }
}
