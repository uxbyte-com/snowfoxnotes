<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OcrStatus;
use App\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stored file as the browser sees it after uploading (resources/js/lib/upload.ts).
 *
 * @property StoredFile $resource
 */
final class StoredFileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $file = $this->resource;

        return [
            'id' => $file->id,
            'kind' => $file->kind->value,
            'name' => $file->name,
            'mime' => $file->mime,
            'size' => $file->size,
            'width' => $file->width,
            'height' => $file->height,
            'url' => $file->url(),
            // Tells the browser to read the PDF right away.
            'textPending' => $file->text_status === OcrStatus::Pending,
        ];
    }
}
