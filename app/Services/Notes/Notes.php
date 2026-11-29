<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Enums\VersionReason;
use App\Exceptions\AccessDenied;
use App\Models\Folder;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Access\ChecksPolicies;
use App\Services\Access\FolderAccess;
use App\Services\Files\Uploads;
use App\Services\Search\Search;
use App\Support\Day;
use App\Support\Text\Markdown;
use App\Support\Text\NoteLinks;
use Illuminate\Support\Facades\Auth;

/**
 * Everything that changes notes – in one place. The browser only calls in;
 * the rules live here.
 */
final readonly class Notes
{
    use ChecksPolicies;

    private const TITLE_MAX_LENGTH = 500;

    public function __construct(
        private Versions $versions,
        private Housekeeping $housekeeping,
        private Uploads $uploads,
        private Search $search,
        private FolderAccess $access,
    ) {}

    /** @param  list<string>  $tags */
    public function create(
        ?string $folderId = null,
        string $title = '',
        string $markdown = '',
        array $tags = [],
        ?string $id = null,
        ?string $date = null,
    ): Note {
        if ($folderId !== null && ! Folder::whereKey($folderId)->exists()) {
            $folderId = null;
        }
        $this->authorize('create', [Note::class, $folderId]);
        $this->assertMayReference(Markdown::fileIds($markdown));
        $author = $this->author();
        $note = Note::forceCreate([
            'id' => $id,
            'folder_id' => $folderId,
            'title' => mb_substr($title, 0, self::TITLE_MAX_LENGTH),
            'markdown' => $markdown,
            'author' => $author,
            'edited_by' => $author,
            'date' => Day::valid($date),
        ]);
        if ($tags !== []) {
            $note->syncTags($tags);
            // Labels are not a note attribute – index again so they are searchable.
            $this->search->index($note);
        }

        return $note;
    }

    /** An uploaded PDF becomes a document of its own. */
    public function createPdf(StoredFile $file, ?string $folderId, int $pages): Note
    {
        $this->assertMayReference([$file->id]);
        $note = $this->create($folderId, mb_substr(preg_replace('/\.pdf$/i', '', $file->name) ?? $file->name, 0, 200));
        $note->forceFill(['pdf_file_id' => $file->id, 'pdf_pages' => max(0, $pages)])->save();

        return $note;
    }

    /**
     * Creates a second copy. Images are not copied: both notes point to the
     * same files, which are cleaned up only once nothing points to them.
     */
    public function duplicate(Note $original): Note
    {
        $this->authorize('view', $original);
        $copy = $this->create(
            $original->folder_id,
            trim($original->title) !== '' ? __(':title (Kopie)', ['title' => $original->title]) : '',
            $original->markdown,
            $original->tags(),
            date: $original->date,
        );
        if ($original->isPdf()) {
            // A PDF gets a file of its own – otherwise deleting one copy would pull the floor from under the other.
            $copy->forceFill($this->uploads->copyPdfFor($original))->save();
        }

        return $copy;
    }

    /**
     * New content from the editor.
     *
     * First it is checked whether the previous state belongs into the history.
     * Whoever works on the content is recorded as "last edited by".
     */
    public function updateContent(Note $note, ?string $markdown = null, ?string $title = null): void
    {
        $changes = [];
        if ($markdown !== null && $markdown !== $note->markdown) {
            $changes['markdown'] = $markdown;
        }
        if ($title !== null && $title !== $note->title) {
            $changes['title'] = mb_substr($title, 0, self::TITLE_MAX_LENGTH);
        }
        if ($changes === []) {
            return;
        }
        $this->authorize('update', $note);
        if (isset($changes['markdown'])) {
            $this->assertMayReference(array_diff(Markdown::fileIds($changes['markdown']), Markdown::fileIds($note->markdown)));
            $this->versions->snapshotBefore($note, $changes['markdown']);
        }
        $changes['edited_by'] = $this->author();
        $changes['revision'] = $note->revision + 1;
        $note->forceFill($changes)->save();
    }

    /**
     * New content from the editor.
     *
     * `$base` is the revision the browser wrote on. If the note moved on
     * elsewhere meanwhile, whoever is typing still wins – but the overwritten
     * version goes into the history instead of vanishing silently.
     */
    public function saveFromEditor(Note $note, string $markdown, int $base): SaveResult
    {
        $conflict = $base > 0 && $base !== $note->revision && $markdown !== $note->markdown;
        if ($conflict) {
            $this->authorize('update', $note);
            $this->versions->store($note, $note->title, $note->markdown, $note->updated_at ?? now(), VersionReason::Conflict);
        }
        $this->updateContent($note, markdown: $markdown);

        return new SaveResult($note->revision, $conflict);
    }

    public function append(Note $note, string $markdown): void
    {
        $this->updateContent($note, markdown: rtrim($note->markdown)."\n\n".$markdown);
    }

    /** @param  iterable<mixed>  $tags */
    public function setTags(Note $note, iterable $tags): void
    {
        $this->authorize('update', $note);
        $note->syncTags($tags);
        $note->forceFill(['edited_by' => $this->author(), 'revision' => $note->revision + 1])->save();
    }

    /** The day the note belongs to – null, or anything that is no day, takes it away. */
    public function setDate(Note $note, ?string $date): void
    {
        $date = Day::valid($date);
        if ($date === $note->date) {
            return;
        }
        $this->authorize('update', $note);
        $note->forceFill(['date' => $date, 'edited_by' => $this->author(), 'revision' => $note->revision + 1])->save();
    }

    public function move(Note $note, ?string $folderId): void
    {
        if ($folderId === null || Folder::whereKey($folderId)->exists()) {
            $this->authorize('move', [$note, $folderId]);
            $note->update(['folder_id' => $folderId]);
        }
    }

    public function togglePinned(Note $note): void
    {
        $this->authorize('update', $note);
        $note->update(['pinned' => ! $note->pinned]);
    }

    /**
     * Marks the note as holding text the AI-Assistant wrote – machine-readable, as
     * the AI Act asks of generated text (Art. 50(2)). It travels along in exports
     * and backups. The mark stays when the text is edited later: nobody can tell
     * from outside how much of it is still the AI's.
     */
    public function markAiText(Note $note): void
    {
        $this->authorize('update', $note);
        if ($note->ai_text_at === null) {
            $note->forceFill(['ai_text_at' => now()])->saveQuietly();
        }
    }

    public function setPinned(Note $note, bool $pinned): void
    {
        $this->authorize('update', $note);
        $note->update(['pinned' => $pinned]);
    }

    public function trash(Note $note): void
    {
        $this->authorize('delete', $note);
        $note->forceFill(['pinned' => false, 'trashed_with_folder' => null])->save();
        $note->delete();
    }

    /** Without its folder the note comes back on the top level. */
    public function restore(Note $note): void
    {
        $this->authorize('restore', $note);
        $note->restore();
        $folderAlive = $note->folder_id !== null && Folder::whereKey($note->folder_id)->exists();
        $note->forceFill(['folder_id' => $folderAlive ? $note->folder_id : null, 'trashed_with_folder' => null])->save();
    }

    public function deleteForever(Note $note): void
    {
        $this->authorize('forceDelete', $note);
        $note->forceDelete();
        $this->housekeeping->pruneFiles();
    }

    /** The current state becomes a version itself, so restoring stays reversible. */
    public function restoreVersion(Note $note, NoteVersion $version): void
    {
        $this->authorize('update', $note);
        $this->versions->store($note, $note->title, $note->markdown, $note->updated_at ?? now(), VersionReason::Restore);
        $note->forceFill([
            'markdown' => $version->markdown,
            'title' => $version->title,
            'edited_by' => $this->author(),
            'revision' => $note->revision + 1,
        ])->save();
    }

    public function clearVersions(Note $note): void
    {
        $this->authorize('update', $note);
        $note->versions()->delete();
    }

    /**
     * The note's links with labels brought up to the current titles, and the
     * targets that no longer exist.
     *
     * @return array{markdown:string, missing:list<string>}
     */
    public function refreshLinks(string $markdown): array
    {
        $targets = NoteLinks::targets($markdown);
        if ($targets === []) {
            return ['markdown' => $markdown, 'missing' => []];
        }
        /** @var array<string, string> $titles */
        $titles = Note::whereIn('id', $targets)->pluck('title', 'id')->all();

        return NoteLinks::refresh($markdown, $titles);
    }

    /** Name of the signed-in account, written as author and editor – "Ich" when nobody is signed in (console, tests). */
    private function author(): string
    {
        return Auth::user()->name ?? __('Ich');
    }

    /**
     * A note may only take in files its author can see. Whatever a visible note
     * points to becomes visible (App\Services\Access\FolderAccess::hiddenFileIds),
     * so a mere id must not open a file from someone else's private folder.
     * Files a template carries were shared with everyone who uses it.
     *
     * @param  iterable<string>  $fileIds
     *
     * @throws AccessDenied
     */
    private function assertMayReference(iterable $fileIds): void
    {
        foreach ($fileIds as $id) {
            if ($this->access->canSeeFile($id) || self::inTemplate($id)) {
                continue;
            }

            throw new AccessDenied(__('Eine Datei in diesem Text gehört zu einer Notiz, die du nicht sehen darfst.'));
        }
    }

    /** Whether a template shows exactly this file – as an image or an attachment, not as part of a longer id. */
    private static function inTemplate(string $fileId): bool
    {
        $id = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $fileId);
        $patterns = ['%(bild:'.$id.')%', '%(datei:'.$id.')%'];

        return Template::query()->where(function ($query) use ($patterns): void {
            foreach ($patterns as $pattern) {
                $query->orWhereRaw("markdown like ? escape '\\'", [$pattern])
                    ->orWhereRaw("structure like ? escape '\\'", [$pattern]);
            }
        })->exists();
    }
}
