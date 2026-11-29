<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\VisibleLabels;
use Database\Factories\LabelFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Labels exist independently of notes: once created they show up in the
 * sidebar right away, even with zero notes.
 *
 * A label only private notes of others carry stays out of sight
 * (App\Models\Scopes\VisibleLabels) – existing still, so `ensure()` finds it.
 *
 * @property string $name
 */
#[Table(key: 'name', keyType: 'string', incrementing: false)]
#[Fillable(['name'])]
#[DateFormat('Y-m-d H:i:s.v')]
#[ScopedBy(VisibleLabels::class)]
class Label extends Model
{
    /** @use HasFactory<LabelFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const MAX_LENGTH = 32;

    /** Creates the label unless it exists – also when only notes this account cannot see carry it. */
    public static function ensure(string $name): void
    {
        self::withoutGlobalScope(VisibleLabels::class)->firstOrCreate(['name' => $name]);
    }

    /** @return BelongsToMany<Note, $this> */
    public function notes(): BelongsToMany
    {
        return $this->belongsToMany(Note::class, 'note_label', 'label', 'note_id', 'name', 'id');
    }

    /**
     * All label names in order – for menus, suggestions and the assistant.
     *
     * @return list<string>
     */
    public static function names(?int $limit = null): array
    {
        $query = self::query()->orderBy('name');
        if ($limit !== null) {
            $query->limit($limit);
        }

        return self::namesOf($query->get());
    }

    /**
     * @param  iterable<self>  $labels
     * @return list<string>
     */
    public static function namesOf(iterable $labels): array
    {
        $names = [];
        foreach ($labels as $label) {
            $names[] = $label->name;
        }

        return $names;
    }

    /** Lower case, without leading `#`, dashes for spaces, at most 32 characters. */
    public static function normalize(string $value): string
    {
        $value = preg_replace('/^#+/u', '', trim($value)) ?? '';
        $value = preg_replace('/\s+/u', '-', $value) ?? '';

        return mb_substr(mb_strtolower($value), 0, self::MAX_LENGTH);
    }
}
