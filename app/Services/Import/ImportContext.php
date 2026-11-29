<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\FileKind;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Files\Uploads;
use App\Support\Ids;
use App\Support\Text\NoteLinks;
use Illuminate\Support\Facades\Auth;

/**
 * What a reader works with: the export, and the way into the app – the
 * planned notes to link to and storage for images and attachments. Files are
 * stored once per source, however many notes embed them.
 */
final class ImportContext
{
    /** Shown in a note – everything else is an attachment. SVG stays one: it can carry scripts. */
    private const IMAGE_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    private const TYPES = [
        'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv', 'md' => 'text/markdown',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg',
        'mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm',
        'zip' => 'application/zip', 'doc' => 'application/msword', 'xls' => 'application/vnd.ms-excel',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'heic' => 'image/heic',
    ];

    private const IMAGE_READ_LIMIT = 30 * 1024 * 1024;

    /** @var array<string, string>|null lower-cased path => planned note id */
    private ?array $byPath = null;

    /**
     * @param  list<PlannedNote>  $notes
     */
    public function __construct(
        public readonly string $package,
        public readonly string $workDir,
        public readonly ?ImportArchive $archive = null,
        public readonly array $notes = [],
        private readonly ?ImportJob $job = null,
        private readonly ?Uploads $uploads = null,
    ) {}

    /** An id for a note that does not exist yet – links can point to it from the start. */
    public function newNoteId(): string
    {
        return Ids::make(Note::ID_PREFIX);
    }

    public function noteAt(string $path): ?string
    {
        if ($this->byPath === null) {
            $this->byPath = [];
            foreach ($this->notes as $note) {
                $this->byPath[mb_strtolower($note->path)] = $note->id;
            }
        }

        return $this->byPath[mb_strtolower($path)] ?? null;
    }

    public function link(string $noteId, string $label): string
    {
        return NoteLinks::format($noteId, $label);
    }

    /**
     * A file from the archive as Markdown: an image shown in the note, anything else a link to it.
     * Null when the archive does not have it.
     */
    public function embed(string $path, string $label = ''): ?string
    {
        if ($this->archive === null || ! $this->archive->has($path)) {
            return null;
        }
        $name = basename($path);
        $archive = $this->archive;
        $size = $archive->size($path);
        // Images are read whole – their size goes into the note's layout; anything else streams through.
        $file = isset(self::IMAGE_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))]) && $size <= self::IMAGE_READ_LIMIT
            ? $this->stored('path:'.$path, function () use ($archive, $path, $name): StoredFile {
                $bytes = $archive->read($path);

                return $this->store($name, strlen($bytes), fn (StoredFile $file) => StoredFile::disk()->put($file->path(), $bytes), $bytes);
            })
            : $this->stored('path:'.$path, fn (): StoredFile => $this->store($name, $size, fn (StoredFile $file) => StoredFile::disk()->writeStream($file->path(), $archive->stream($path))));

        return self::markdown($file, $label !== '' ? $label : $name);
    }

    /** Bytes that came inside a note (Evernote) – the same way, deduplicated by their content. */
    public function embedBytes(string $bytes, string $name, string $label = ''): string
    {
        return self::markdown($this->storeBytes($bytes, $name), $label !== '' ? $label : $name);
    }

    /** The file itself – image or attachment by its name, as everywhere in importing (also template packages). */
    public function storeBytes(string $bytes, string $name): StoredFile
    {
        return $this->stored('md5:'.md5($bytes), fn (): StoredFile => $this->store($name, strlen($bytes), fn (StoredFile $file) => StoredFile::disk()->put($file->path(), $bytes), $bytes));
    }

    /** @param  callable(): StoredFile  $create */
    private function stored(string $source, callable $create): StoredFile
    {
        $known = isset($this->job->files[$source]) ? StoredFile::find($this->job->files[$source]) : null;
        if ($known !== null) {
            return $known;
        }
        $file = $create();
        if ($this->job !== null) {
            $this->job->files[$source] = $file->id;
            $this->job->filesStored++;
        }

        return $file;
    }

    /** @param  callable(StoredFile): mixed  $write */
    private function store(string $name, int $size, callable $write, ?string $bytes = null): StoredFile
    {
        $this->uploads?->ensureDirectory();
        $this->uploads?->assertSpaceFor($size);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $image = self::IMAGE_TYPES[$extension] ?? null;
        $kind = $image !== null ? FileKind::Image : FileKind::Attachment;
        $dimensions = $image !== null && $bytes !== null ? @getimagesizefromstring($bytes) : false;
        $file = StoredFile::forceCreate([
            'id' => Ids::make($kind->idPrefix()),
            'kind' => $kind,
            'name' => mb_substr($name !== '' ? $name : __('Datei'), 0, 200),
            'mime' => $image ?? self::TYPES[$extension] ?? 'application/octet-stream',
            'size' => $size,
            'received' => $size,
            'complete' => true,
            'width' => is_array($dimensions) ? $dimensions[0] : null,
            'height' => is_array($dimensions) ? $dimensions[1] : null,
            'owner_id' => Auth::id(),
        ]);
        $write($file);

        return $file;
    }

    private static function markdown(StoredFile $file, string $label): string
    {
        $label = trim(str_replace(['[', ']', "\n"], ['(', ')', ' '], $label));

        return $file->isImage() ? '!['.$label.'](bild:'.$file->id.')' : '['.$label.'](datei:'.$file->id.')';
    }
}
