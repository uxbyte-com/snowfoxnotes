<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Enums\FileKind;
use App\Enums\Language;
use App\Models\Annotation;
use App\Models\FilePage;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\Template;
use App\Services\Access\FolderAccess;
use App\Settings\InstanceSettings;
use App\Support\Locale;
use App\Support\ZipStream;
use Carbon\CarbonInterface;

/**
 * The complete backup – everything in one ZIP, written as a stream.
 *
 * - `notizen.json` – the whole collection in the shape the old app wrote
 *   (format 4). So the backup can be read back here – and in the old app if
 *   need be.
 * - `dateien/<id>__<name>` – every file: images, attachments, PDFs.
 * - `LIESMICH.txt` – what this is and how to get it back.
 *
 * It holds what the person who downloads it may see – folders shared with
 * others only, private folders of others not (App\Services\Access\FolderAccess).
 *
 * File and key names are German because they are part of that format.
 */
final readonly class BackupExport
{
    private const README = <<<'TEXT'
        Sicherung von Snowfox Notes
        ============================

        notizen.json
            Der gesamte Bestand: Notizen, Ordner, Labels, Vorlagen, Versionsverlauf
            und PDF-Anmerkungen. Einlesen über Einstellungen → Sichern und
            Einlesen → Sicherung einlesen – dabei gleich das ganze ZIP wählen, dann kommen die Dateien mit.

        dateien/
            Die Dateien selbst – jede unter ihrer Kennung und ihrem Namen. Die
            Kennung vor dem doppelten Unterstrich ist die, unter der die App sie
            kennt; der Name dahinter dient nur der Lesbarkeit.

        Nicht enthalten
            Konten und Passwörter, die Schlüssel für den AI-Assistant und die
            Gerätesachen (Erscheinungsbild, Akzentfarbe).
        TEXT;

    /** The same in English – the file keeps its German name, which is part of the format. */
    private const README_EN = <<<'TEXT'
        Snowfox Notes backup
        ====================

        notizen.json
            Everything: notes, folders, labels, templates, version history
            and PDF annotations. Import it under Settings → Backup and
            import → Import backup – pick the whole ZIP, then the files come along.

        dateien/
            The files themselves – each under its id and its name. The id
            before the double underscore is the one the app knows it by; the
            name after it is only there to make it readable.

        Not included
            Accounts and passwords, the keys for the assistant and the
            per-device settings (appearance, accent color).
        TEXT;

    private const FORMAT = 'notizen-export';

    private const FORMAT_VERSION = 4;

    public function __construct(private InstanceSettings $settings) {}

    /** `instance`: the whole instance, private folders of every account included. */
    public function fileName(bool $instance = false): string
    {
        return 'snowfox-notes-'.($instance ? 'instanz' : 'sicherung').'-'.now()->format('Y-m-d').'.zip';
    }

    /**
     * Writes the archive. Build the JSON before the first byte goes out: if it
     * fails there, the user gets an error message instead of half an archive.
     */
    public function write(ZipStream $zip, string $json): void
    {
        $this->writeIntro($zip, $json);
        // Update packages are no content – and they carry an .env with keys.
        StoredFile::query()->complete()->whereNotIn('kind', [FileKind::Update, FileKind::Import])->orderBy('created_at')
            ->each(fn (StoredFile $file) => $this->writeFile($zip, $file));
    }

    /** What comes first: the read-me and the collection. The automatic backup (AutoBackup) writes the files in steps after it. */
    public function writeIntro(ZipStream $zip, string $json): void
    {
        $zip->addText('LIESMICH.txt', Locale::current() === Language::English ? self::README_EN : self::README);
        $zip->addText('notizen.json', $json);
    }

    /** One file under `dateien/` – if the person backing up may see it. */
    public function writeFile(ZipStream $zip, StoredFile $file): void
    {
        if (app(FolderAccess::class)->canSeeFile($file->id)) {
            $zip->addFile('dateien/'.$file->id.'__'.self::safeName($file->name), $file->absolutePath());
        }
    }

    /** A file name that is harmless in every archive and on every system. */
    public static function safeName(string $name): string
    {
        $clean = preg_replace('#[/\\\\:*?"<>|]+#', '_', $name) ?? $name;
        $clean = ltrim(trim(str_replace(["\r", "\n", "\0"], '', $clean)), '.');

        return $clean === '' ? __('Datei') : mb_substr($clean, 0, 120);
    }

    /** The collection as JSON – the same shape as the old app's backup (format 4). */
    public function json(): string
    {
        return json_encode([
            'format' => self::FORMAT,
            'version' => self::FORMAT_VERSION,
            'exportedAt' => now()->getTimestampMs(),
            'quelle' => 'server',
            'folders' => Folder::withTrashed()->orderBy('position')->get()->map(fn (Folder $folder): array => [
                'id' => $folder->id,
                'parentId' => $folder->parent_id,
                'name' => $folder->name,
                'color' => $folder->color,
                'icon' => $folder->icon,
                'order' => $folder->position,
                'createdAt' => self::ms($folder->created_at),
                'updatedAt' => self::ms($folder->updated_at),
                'deletedAt' => self::ms($folder->deleted_at),
                'trashedWith' => $folder->trashed_with,
            ]),
            'notes' => Note::withTrashed()->with(['labels', 'pdf'])->get()->map(fn (Note $note): array => $this->note($note)),
            'labels' => Label::orderBy('name')->pluck('name'),
            'templates' => Template::orderBy('name')->get()->map(fn (Template $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'title' => $template->title,
                'markdown' => $template->markdown,
                'tags' => $template->tags ?? [],
                'createdAt' => self::ms($template->created_at),
            ] + array_filter([
                // Since templates have a gallery – the old app ignores them.
                'description' => $template->description,
                'category' => $template->category,
                'folder' => $template->folder,
                'structure' => $template->structure,
                'package' => $template->package,
                'packageKey' => $template->package_key,
            ], fn (mixed $value): bool => $value !== null && $value !== '')),
            'settings' => ['trashDays' => $this->settings->trashPeriod()->value],
            'images' => (object) $this->images(),
            'versions' => (object) $this->versions(),
            'annotations' => (object) $this->annotations(),
            'pdfText' => (object) array_map(fn (array $pages): object => (object) $pages, $this->pdfText()),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '{}';
    }

    /** @return array<string, mixed> */
    private function note(Note $note): array
    {
        // Null values are left out – except those whose absence would mean something else.
        $keepNull = ['folderId', 'deletedAt', 'trashedWithFolder'];

        return array_filter([
            'id' => $note->id,
            'folderId' => $note->folder_id,
            'title' => $note->title,
            'markdown' => $note->markdown,
            'tags' => $note->tags(),
            'author' => $note->author,
            'editedBy' => $note->edited_by,
            'createdAt' => self::ms($note->created_at),
            'updatedAt' => self::ms($note->updated_at),
            'pinned' => $note->pinned,
            'date' => $note->date,
            // Text by the AI-Assistant stays marked after a restore.
            'aiTextAt' => self::ms($note->ai_text_at),
            'deletedAt' => self::ms($note->deleted_at),
            'trashedWithFolder' => $note->trashed_with_folder,
            'pdf' => $note->pdf !== null ? [
                'fileId' => $note->pdf->id,
                'name' => $note->pdf->name,
                'size' => $note->pdf->size,
                'pages' => (int) $note->pdf_pages,
            ] : null,
        ], fn (mixed $value, string $key): bool => $value !== null || in_array($key, $keepNull, true), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array<string, array<string, mixed>> images and attachments; the bytes are in dateien/ */
    private function images(): array
    {
        $images = [];
        $access = app(FolderAccess::class);
        StoredFile::query()->media()->complete()->each(function (StoredFile $file) use (&$images, $access): void {
            if (! $access->canSeeFile($file->id)) {
                return;
            }
            $images[$file->id] = array_filter([
                'data' => '',
                'imServer' => true,
                'mime' => $file->mime,
                'width' => $file->width ?? 0,
                'height' => $file->height ?? 0,
                'createdAt' => self::ms($file->created_at),
                'name' => $file->kind === FileKind::Attachment ? $file->name : null,
                'size' => $file->size,
            ], fn (mixed $value): bool => $value !== null);
        });

        return $images;
    }

    /** @return array<string, list<array{at:int|null, title:string, markdown:string}>> */
    private function versions(): array
    {
        $versions = [];
        // Only of notes the downloader sees – a version holds the full text (App\Services\Access\FolderAccess).
        NoteVersion::whereIn('note_id', Note::withTrashed()->select('notes.id'))->orderByDesc('saved_at')->each(function (NoteVersion $version) use (&$versions): void {
            $versions[$version->note_id][] = [
                'at' => self::ms($version->saved_at),
                'title' => $version->title,
                'markdown' => $version->markdown,
            ];
        });

        return $versions;
    }

    /** @return array<string, array<string, mixed>> keyed "noteId:page" */
    private function annotations(): array
    {
        $annotations = [];
        Annotation::whereIn('note_id', Note::withTrashed()->select('notes.id'))->orderBy('note_id')->orderBy('page')->get()->each(function (Annotation $annotation) use (&$annotations): void {
            $annotations[$annotation->note_id.':'.$annotation->page] = [
                'strokes' => $annotation->strokes,
                'comments' => $annotation->comments,
                'updatedAt' => self::ms($annotation->updated_at) ?? 0,
            ];
        });

        return $annotations;
    }

    /**
     * Recognised PDF text – otherwise it would have to be recognised (and paid for) again after importing.
     *
     * @return array<string, array<int, string>> file id => page number => text
     */
    private function pdfText(): array
    {
        $text = [];
        $hidden = app(FolderAccess::class)->hiddenFileIds();
        foreach (FilePage::whereNotIn('file_id', array_keys($hidden))->orderBy('file_id')->orderBy('page')->cursor() as $page) {
            $text[$page->file_id][$page->page] = $page->text;
        }

        return $text;
    }

    private static function ms(?CarbonInterface $date): ?int
    {
        return $date?->getTimestampMs();
    }
}
