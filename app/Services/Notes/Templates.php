<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Folder;
use App\Models\Note;
use App\Models\Template;
use App\Services\Access\FolderAccess;
use App\Support\Day;
use App\Support\Ids;
use App\Support\Text\Placeholders;
use Illuminate\Support\Carbon;

/**
 * Templates for new notes – of one note, or a structure: a folder with its
 * subfolders and notes, created together. Saved from a note or a folder, used
 * from the plus menu, kept in Einstellungen → Vorlagen.
 *
 * A template saved under a name that exists already takes that one's place –
 * that is how one changes a template (the browser asks first).
 */
final readonly class Templates
{
    private const NAME_MAX_LENGTH = 200;

    private const DESCRIPTION_MAX_LENGTH = 500;

    private const CATEGORY_MAX_LENGTH = 60;

    private const FOLDER_MAX_LENGTH = 500;

    public function __construct(private Notes $notes, private Folders $folders, private FolderAccess $access) {}

    /** The template of that kind with that name – what saving under it would replace. */
    public function named(string $name, bool $structure = false): ?Template
    {
        return Template::query()
            ->whereRaw('lower(name) = lower(?)', [self::name($name, '')])
            ->when($structure, fn ($query) => $query->whereNotNull('structure'), fn ($query) => $query->whereNull('structure'))
            ->first();
    }

    public function createFrom(Note $note, string $name): Template
    {
        $template = $this->named($name) ?? new Template(['name' => self::name($name, trim($note->title) ?: __('Vorlage'))]);
        $template->fill(['title' => $note->title, 'markdown' => $note->markdown, 'tags' => $note->tags()])->save();

        return $template;
    }

    /**
     * A folder with everything in it. PDF documents stay out – a template is text.
     */
    public function createFromFolder(Folder $folder, string $name): Template
    {
        $tree = FolderTree::load();
        $ids = $tree->withDescendants([$folder->id]);
        $depth = count($tree->pathNames($folder->id));
        $below = fn (?string $id): array => array_slice($tree->pathNames($id), $depth);

        $folders = [];
        foreach ($ids as $id) {
            $folders[] = ['path' => $below($id), 'icon' => (string) $tree->find($id)?->icon];
        }
        $notes = [];
        foreach (Note::with('labels')->whereIn('folder_id', $ids)->whereNull('pdf_file_id')->orderBy('created_at')->get() as $note) {
            $notes[] = ['key' => $note->id, 'path' => $below($note->folder_id), 'title' => $note->title, 'markdown' => $note->markdown, 'tags' => $note->tags()];
        }

        $template = $this->named($name, structure: true) ?? new Template(['name' => self::name($name, $folder->name), 'folder' => $folder->name]);
        $template->fill(['structure' => ['folders' => $folders, 'notes' => $notes]])->save();

        return $template;
    }

    /** What the gallery lets one change besides the content. */
    public function describe(Template $template, string $name, string $description, string $category, string $folder): void
    {
        $template->update([
            'name' => self::name($name, $template->name),
            'description' => mb_substr(trim($description), 0, self::DESCRIPTION_MAX_LENGTH),
            'category' => mb_substr(trim($category), 0, self::CATEGORY_MAX_LENGTH),
            'folder' => mb_substr(trim(preg_replace('#\s*/\s*#', '/', $folder) ?? '', ' /'), 0, self::FOLDER_MAX_LENGTH),
        ]);
    }

    public function delete(Template $template): void
    {
        $this->discardDraft($template);
        $template->delete();
    }

    /**
     * New notes from the template – placeholders filled in. One note goes to
     * the template's folder if it names one, otherwise to `$folderId`; a
     * structure becomes a new folder inside `$folderId`.
     *
     * With `$day` (`Y-m-d`, from the calendar) the placeholders speak of that
     * day instead of today, and a single note is dated to it.
     *
     * @return Note the note to open – null for a structure without notes
     */
    public function use(Template $template, ?string $folderId, ?string $day = null): ?Note
    {
        $day = Day::valid($day);
        $now = $day !== null ? Day::carbon($day)->setTimeFrom(now(config('app.timezone'))) : now();
        if ($template->isStructure()) {
            return $this->useStructure($template, $folderId, $now);
        }

        return $this->notes->create(
            $this->target($template, $folderId, $now),
            Placeholders::fill($template->title, $now),
            Placeholders::fill($template->markdown, $now),
            $template->tags ?? [],
            date: $day,
        );
    }

    /**
     * The content to change: a note with the template's text as it is, placeholders
     * and all. App\Livewire\NoteEditor offers to take it back or let it go.
     */
    public function edit(Template $template): Note
    {
        $draft = $template->draft_note_id !== null ? Note::find($template->draft_note_id) : null;
        if ($draft === null) {
            $draft = $this->notes->create(null, $template->title, $template->markdown, $template->tags ?? []);
            $template->update(['draft_note_id' => $draft->id]);
        }

        return $draft;
    }

    /** The template whose content this note is being edited in. */
    public function draftOf(Note $note): ?Template
    {
        return Template::where('draft_note_id', $note->id)->first();
    }

    /** The draft becomes the template's content – and goes. */
    public function applyDraft(Template $template): void
    {
        $draft = $template->draft_note_id !== null ? Note::find($template->draft_note_id) : null;
        if ($draft !== null) {
            $template->fill(['title' => $draft->title, 'markdown' => $draft->markdown, 'tags' => $draft->tags()]);
        }
        $this->discardDraft($template);
    }

    public function discardDraft(Template $template): void
    {
        $draft = $template->draft_note_id !== null ? Note::find($template->draft_note_id) : null;
        $template->fill(['draft_note_id' => null])->save();
        if ($draft !== null) {
            $this->notes->deleteForever($draft);
        }
    }

    /**
     * Where a note of the template goes: its folder path, created where missing –
     * unless someone else's folder of that name stands in the way.
     */
    private function target(Template $template, ?string $folderId, Carbon $now): ?string
    {
        $names = self::path(Placeholders::fill($template->folder, $now));
        if ($names === []) {
            return $folderId;
        }
        $top = Folder::whereNull('parent_id')->whereRaw('lower(name) = lower(?)', [$names[0]])->first();
        if ($top !== null && ! $this->access->canWrite($top->id)) {
            return $folderId;
        }

        return $this->folders->findOrCreatePath(null, $names);
    }

    private function useStructure(Template $template, ?string $folderId, Carbon $now): ?Note
    {
        $structure = $template->structure ?? ['folders' => [], 'notes' => []];
        $root = $this->folders->create($folderId, Placeholders::fill($template->folder, $now) ?: $template->name);
        $folders = ['' => $root->id];
        foreach ($structure['folders'] as $folder) {
            $id = $this->folders->findOrCreatePath($root->id, $folder['path']) ?? $root->id;
            $folders[implode('/', $folder['path'])] = $id;
            if ($folder['icon'] !== '' && ($created = Folder::find($id)) !== null) {
                $this->folders->setIcon($created, $folder['icon']);
            }
        }

        // Every note gets its id first – links between them point to the new notes.
        $ids = [];
        foreach ($structure['notes'] as $note) {
            $ids[$note['key']] = Ids::make(Note::ID_PREFIX);
        }
        $first = null;
        foreach ($structure['notes'] as $note) {
            $markdown = (string) preg_replace_callback('/\[\[([\w-]+)\|/', fn (array $m): string => '[['.($ids[$m[1]] ?? $m[1]).'|', Placeholders::fill($note['markdown'], $now));
            $created = $this->notes->create(
                $folders[implode('/', $note['path'])] ?? $this->folders->findOrCreatePath($root->id, $note['path']),
                Placeholders::fill($note['title'], $now),
                $markdown,
                $note['tags'],
                $ids[$note['key']],
            );
            $first ??= $created;
        }

        return $first;
    }

    /** @return list<string> */
    private static function path(string $folder): array
    {
        return array_values(array_filter(array_map('trim', explode('/', $folder)), fn (string $name): bool => $name !== ''));
    }

    private static function name(string $name, string $fallback): string
    {
        return mb_substr(trim($name) !== '' ? trim($name) : $fallback, 0, self::NAME_MAX_LENGTH);
    }
}
