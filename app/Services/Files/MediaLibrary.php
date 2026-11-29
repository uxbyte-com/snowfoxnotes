<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Services\Notes\Housekeeping;
use App\Support\Text\Markdown;
use Illuminate\Support\Collection;

/** Images and attachments: the gallery, each file with the first note that uses it, and what a note embeds. */
final readonly class MediaLibrary
{
    public function __construct(private Housekeeping $housekeeping) {}

    /**
     * `kept`: no live note shows the file, but a version, a template or a note
     * in the trash still does – bringing those back must find it. It cannot be
     * cleared away then.
     *
     * @return Collection<int, array{file:StoredFile, owner:Note|null, kept:bool}> newest first
     */
    public function files(): Collection
    {
        $owners = [];
        Note::select(['id', 'title', 'markdown'])->orderByDesc('updated_at')->each(function (Note $note) use (&$owners): void {
            foreach (Markdown::fileIds($note->markdown) as $id) {
                $owners[$id] ??= $note;
            }
        });
        $referenced = $this->housekeeping->referencedFileIds();

        $hidden = app(FolderAccess::class)->hiddenFileIds();

        return StoredFile::query()->media()->complete()->latest()->get()
            // What only notes the person cannot see hold stays out of sight.
            ->reject(fn (StoredFile $file): bool => isset($hidden[$file->id]))
            ->values()
            ->map(fn (StoredFile $file): array => [
                'file' => $file,
                'owner' => $owners[$file->id] ?? null,
                'kept' => ! isset($owners[$file->id]) && isset($referenced[$file->id]),
            ]);
    }

    /**
     * What the editor needs to know about the files a text embeds, by id.
     *
     * @return array<string, array{kind:string, name:string, mime:string, size:int, width:?int, height:?int}>
     */
    public function embeddedIn(string $markdown): array
    {
        return StoredFile::whereIn('id', Markdown::fileIds($markdown))->get()->mapWithKeys(fn (StoredFile $file): array => [$file->id => [
            'kind' => $file->kind->value,
            'name' => $file->name,
            'mime' => $file->mime,
            'size' => $file->size,
            'width' => $file->width,
            'height' => $file->height,
        ]])->all();
    }

    /** Removes an image or attachment nothing refers to any more – PDFs and update packages are not media. */
    public function remove(string $id): void
    {
        if (isset($this->housekeeping->referencedFileIds()[$id])) {
            return;
        }
        StoredFile::query()->media()->find($id)?->purge();
    }
}
