<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPrefixedId;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A mention: someone was called into a note with `@`.
 *
 * Title and excerpt are a snapshot on purpose – they say why someone was
 * called, even if the note looks different by now.
 *
 * The timestamp columns keep their second-precision declaration on purpose: SQLite stores the #[DateFormat] milliseconds anyway.
 *
 * @property string $id
 * @property string $note_id
 * @property int|null $from_user_id
 * @property int $to_user_id
 * @property string $title
 * @property string $excerpt
 * @property Carbon|null $seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['note_id', 'from_user_id', 'to_user_id', 'title', 'excerpt', 'seen_at'])]
#[DateFormat('Y-m-d H:i:s.v')]
class Mention extends Model
{
    use HasPrefixedId;

    public const ID_PREFIX = 'mn_';

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class)->withTrashed();
    }
}
