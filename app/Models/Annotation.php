<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasCompositeKey;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Annotations on one PDF page: strokes and comments, in fractions of the page
 * (0…1) so they sit at the same spot at every zoom level.
 *
 * One row per page – a stroke on page 40 does not rewrite the whole script.
 *
 * @property string $note_id
 * @property int $page
 * @property array<int, mixed> $strokes
 * @property array<int, mixed> $comments
 */
#[Fillable(['note_id', 'page', 'strokes', 'comments'])]
#[DateFormat('Y-m-d H:i:s.v')]
class Annotation extends Model
{
    use HasCompositeKey;

    public const CREATED_AT = null;

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['strokes' => 'array', 'comments' => 'array', 'page' => 'integer'];
    }

    protected function compositeKey(): array
    {
        return ['note_id', 'page'];
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class)->withTrashed();
    }
}
