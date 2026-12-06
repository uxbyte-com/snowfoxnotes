<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPrefixedId;
use App\Models\Scopes\VisibleNotes;
use App\Observers\NoteObserver;
use App\Support\Text\Markdown;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A note. Its content is Markdown – the editor shows it formatted.
 *
 * A PDF is not a kind of its own but a note that carries a file instead of
 * text: folders, labels, pinning and trash keep working unchanged.
 *
 * Who sees a note follows its folder (App\Services\Access\FolderAccess):
 * queries leave out what the signed-in account may not see.
 *
 * @property string $id
 * @property string|null $folder_id
 * @property string $title
 * @property string $markdown
 * @property string $author
 * @property string $edited_by
 * @property bool $pinned
 * @property string|null $trashed_with_folder
 * @property string|null $pdf_file_id
 * @property int|null $pdf_pages
 * @property string|null $date the day the note belongs to, `Y-m-d` – shown in the calendar
 * @property Carbon|null $ai_text_at when the AI-Assistant first wrote text into the note (App\Services\Notes\Notes::markAiText)
 * @property string|null $keywords_source hash of the text the keywords were taken from (App\Services\Notes\Keywords)
 * @property int $revision
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Folder|null $folder
 * @property-read StoredFile|null $pdf
 */
#[Fillable(['folder_id', 'title', 'markdown', 'date', 'pinned'])]
#[DateFormat('Y-m-d H:i:s.v')]
#[ObservedBy(NoteObserver::class)]
#[ScopedBy(VisibleNotes::class)]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory, HasPrefixedId, SoftDeletes;

    public const ID_PREFIX = 'nt_';

    protected $attributes = [
        'title' => '',
        'markdown' => '',
        'author' => '',
        'edited_by' => '',
        'pinned' => false,
        'revision' => 1,
    ];

    protected function casts(): array
    {
        return [
            'pinned' => 'boolean',
            'revision' => 'integer',
            'pdf_pages' => 'integer',
            'ai_text_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class)->withTrashed();
    }

    /** @return BelongsToMany<Label, $this> */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'note_label', 'note_id', 'label', 'id', 'name');
    }

    /** @return HasMany<NoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(NoteVersion::class)->orderByDesc('saved_at');
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    /** @return HasMany<Mention, $this> */
    public function mentions(): HasMany
    {
        return $this->hasMany(Mention::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function pdf(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function pdfs(Builder $query): void
    {
        $query->whereNotNull('pdf_file_id');
    }

    /**
     * Notes with a link `[[id|…]]` to the given one – the note itself excluded.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function linkingTo(Builder $query, string $noteId): void
    {
        $query->where('id', '!=', $noteId)->where('markdown', 'like', '%[['.$noteId.'|%');
    }

    /** @return list<string> */
    public function tags(): array
    {
        $names = Label::namesOf($this->relationLoaded('labels') ? $this->labels : $this->labels()->get());
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * The keywords the AI picked out of the note (App\Services\Notes\Keywords), most important first.
     *
     * @return list<string>
     */
    public function keywords(): array
    {
        return array_values(array_map(strval(...), DB::table('note_keywords')
            ->where('note_id', $this->id)
            ->where('dismissed', false)
            ->orderBy('position')
            ->pluck('keyword')
            ->all()));
    }

    /**
     * Sets the labels – new ones show up in the sidebar right away.
     *
     * @param  iterable<mixed>  $tags
     */
    public function syncTags(iterable $tags): void
    {
        $clean = collect($tags)
            ->map(fn (mixed $tag): string => Label::normalize((string) $tag))
            ->filter()
            ->unique()
            ->values();
        foreach ($clean as $name) {
            Label::ensure($name);
        }
        $this->labels()->sync($clean->all());
        $this->unsetRelation('labels');
    }

    public function isPdf(): bool
    {
        return $this->pdf_file_id !== null;
    }

    public function displayTitle(): string
    {
        $title = trim($this->title);
        if ($title !== '') {
            return $title;
        }
        $preview = Markdown::plainText(Markdown::covered($this->markdown), 40);

        return $preview !== '' ? $preview : ($this->isPdf() ? 'PDF' : __('Neue Notiz'));
    }

    public function preview(int $max = 160): string
    {
        return Markdown::plainText(Markdown::covered($this->markdown), $max);
    }
}
