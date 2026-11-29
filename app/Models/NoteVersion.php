<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VersionReason;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $note_id
 * @property string $title
 * @property string $markdown
 * @property Carbon $saved_at
 * @property VersionReason $reason
 */
#[Fillable(['note_id', 'title', 'markdown', 'saved_at', 'reason'])]
#[WithoutTimestamps]
#[DateFormat('Y-m-d H:i:s.v')]
class NoteVersion extends Model
{
    protected function casts(): array
    {
        return ['saved_at' => 'datetime', 'reason' => VersionReason::class];
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class)->withTrashed();
    }
}
