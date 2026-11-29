<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasCompositeKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The recognised text of one page of a PDF. It hangs on the file, not on the
 * note: a PDF can be a document of its own or sit in a note as an attachment.
 *
 * @property string $file_id
 * @property int $page
 * @property string $text
 */
#[Table('file_pages', timestamps: false)]
#[Fillable(['file_id', 'page', 'text'])]
class FilePage extends Model
{
    use HasCompositeKey;

    protected function casts(): array
    {
        return ['page' => 'integer'];
    }

    protected function compositeKey(): array
    {
        return ['file_id', 'page'];
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
