<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileKind;
use App\Enums\OcrStatus;
use App\Models\Concerns\HasPrefixedId;
use Database\Factories\StoredFileFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Image, attachment or PDF. The bytes live on disk; this row only says what
 * the file is. Large files arrive in chunks; `received` counts along.
 *
 * @property string $id
 * @property FileKind $kind
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property int $received
 * @property bool $complete
 * @property int|null $width
 * @property int|null $height
 * @property int|null $owner_id
 * @property OcrStatus|null $text_status text recognition of PDFs; null = nothing to recognise
 * @property int $text_pages
 * @property int|null $text_total page count a browser found; null: nobody has read the file yet
 * @property int $text_attempts requests to Mistral that did not finish
 * @property string|null $text_error
 * @property string|null $text_remote
 * @property Carbon|null $text_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('files')]
#[Fillable(['kind', 'name', 'mime', 'size', 'received', 'complete', 'width', 'height'])]
#[DateFormat('Y-m-d H:i:s.v')]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory, HasPrefixedId;

    /** Fallback only – callers create files with the prefix of their kind (FileKind::idPrefix). */
    public const ID_PREFIX = 'da_';

    protected function casts(): array
    {
        return [
            'kind' => FileKind::class,
            'size' => 'integer',
            'received' => 'integer',
            'complete' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
            'text_status' => OcrStatus::class,
            'text_pages' => 'integer',
            'text_total' => 'integer',
            'text_attempts' => 'integer',
            'text_at' => 'datetime',
        ];
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('notes.files.disk'));
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Recognised text, one row per page.
     *
     * @return HasMany<FilePage, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(FilePage::class, 'file_id');
    }

    /**
     * Images and attachments – what the media library shows.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function media(Builder $query): void
    {
        $query->whereIn('kind', FileKind::media());
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function complete(Builder $query): void
    {
        $query->where('complete', true);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function ofKind(Builder $query, FileKind $kind): void
    {
        $query->where('kind', $kind);
    }

    /** Path on the files disk. */
    public function path(): string
    {
        return config('notes.files.directory').'/'.$this->id.'.bin';
    }

    public function absolutePath(): string
    {
        return self::disk()->path($this->path());
    }

    public function url(): string
    {
        return route('files.show', $this->id);
    }

    public function isImage(): bool
    {
        return $this->kind === FileKind::Image;
    }

    /** Removes the file together with its row and recognised text. */
    public function purge(): void
    {
        self::disk()->delete($this->path());
        $this->pages()->delete();
        $this->delete();
    }
}
