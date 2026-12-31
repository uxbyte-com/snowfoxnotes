<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Enums\FileKind;
use App\Enums\OcrStatus;
use App\Enums\VersionReason;
use App\Exceptions\ImportRejected;
use App\Models\Annotation;
use App\Models\FilePage;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\Template;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Files\Uploads;
use App\Services\Notes\TemplateStructure;
use App\Services\Notes\Versions;
use App\Services\Ocr\OcrQueue;
use App\Services\Search\Search;
use App\Support\Day;
use App\Support\Ids;
use App\Support\Milliseconds;
use App\Support\Palette;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * Reads backups – of this app and of the old one.
 *
 * Two forms arrive: the JSON file from "Exportieren" (format 1 to 4) and the
 * ZIP of BackupExport / the old PHP server, which carries the same JSON file
 * plus the files under `dateien/<id>__<name>`.
 *
 * The collection is **supplemented**, not replaced: on a shared server,
 * "replace everything" would be too big a hammer. What exists already (same
 * id) is only overwritten when the backup carries the newer state.
 *
 * One instance per import – it keeps the open archive and the counters.
 */
final class LegacyImport
{
    /** @var array<string, string> files in the ZIP: id => path in the archive */
    private array $zipFiles = [];

    private ?ZipArchive $zip = null;

    private ImportSummary $summary;

    public function __construct(
        private readonly Uploads $uploads,
        private readonly OcrQueue $ocr,
        private readonly Search $search,
        private readonly Versions $versions,
    ) {
        $this->summary = new ImportSummary;
    }

    /**
     * A JSON or ZIP file, recognised by its first bytes.
     *
     * Restoring writes past every folder's sharing – a backup of the whole
     * instance has to come back whole. Hence admins only (and the console);
     * Settings → Sichern und Einlesen is theirs alone.
     */
    public function fromPath(string $path): ImportSummary
    {
        $user = Auth::user();
        if ($user instanceof User && ! $user->isAdmin()) {
            throw new ImportRejected(__('Sicherungen einlesen dürfen nur Admins.'));
        }

        return FolderAccess::unrestricted(fn (): ImportSummary => $this->readPath($path));
    }

    private function readPath(string $path): ImportSummary
    {
        $head = (string) file_get_contents($path, false, null, 0, 4);
        if ($head === "PK\x03\x04") {
            return $this->fromZip($path);
        }

        return $this->fromJson((string) file_get_contents($path));
    }

    public function fromZip(string $path): ImportSummary
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new ImportRejected(__('Das Archiv lässt sich nicht öffnen.'));
        }
        $this->zip = $zip;
        $json = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (basename($name) === 'notizen.json') {
                $json = $zip->getFromIndex($i);
            } elseif (preg_match('#(?:^|/)dateien/([A-Za-z0-9_-]{4,64})__#', $name, $m) === 1) {
                $this->zipFiles[$m[1]] = $name;
            }
        }
        if (! is_string($json)) {
            throw new ImportRejected(__('Im Archiv fehlt notizen.json.'));
        }
        try {
            return $this->fromJson($json);
        } finally {
            $zip->close();
            $this->zip = null;
        }
    }

    public function fromJson(string $json): ImportSummary
    {
        $data = json_decode($json, true);
        if (! is_array($data) || (! isset($data['notes']) && ! isset($data['folders']))) {
            throw new ImportRejected(__('Die Datei enthält keine gültige Sicherung.'));
        }

        DB::transaction(function () use ($data) {
            $this->folders($data);
            $this->labels($data);
            $this->files($data['images'] ?? []);
            $this->notes($data['notes'] ?? []);
            $this->templates($data['templates'] ?? []);
            $this->versions($data['versions'] ?? []);
            $this->annotations($data['annotations'] ?? []);
            $this->pdfText(is_array($data['pdfText'] ?? null) ? $data['pdfText'] : []);
        });
        // What came without text waits for recognition.
        StoredFile::query()->complete()->whereNull('text_status')->get()->each(fn (StoredFile $file) => $this->ocr->enqueue($file));
        $this->search->rebuild();

        return $this->summary;
    }

    /** Milliseconds since the epoch, as the old app stored times. */
    private static function time(mixed $ms): ?Carbon
    {
        return is_numeric($ms) && $ms > 0 ? Milliseconds::toDate((int) $ms) : null;
    }

    /** @param  array<string, mixed>  $data */
    private function folders(array $data): void
    {
        // Very old versions knew notebooks – they become top-level folders.
        $rows = [];
        foreach ($data['notebooks'] ?? [] as $notebook) {
            $rows[] = ['id' => $notebook['id'] ?? null, 'parentId' => null] + $notebook;
        }
        foreach ($data['folders'] ?? [] as $folder) {
            $folder['parentId'] = array_key_exists('parentId', $folder) ? $folder['parentId'] : ($folder['notebookId'] ?? null);
            $rows[] = $folder;
        }
        foreach ($rows as $index => $row) {
            if (! Ids::valid($row['id'] ?? null)) {
                continue;
            }
            $existing = Folder::withTrashed()->find($row['id']);
            $updated = self::time($row['updatedAt'] ?? null) ?? now();
            if ($existing && $existing->updated_at && $existing->updated_at->greaterThanOrEqualTo($updated)) {
                $this->summary->skipped++;

                continue;
            }
            $folder = $existing ?? (new Folder)->forceFill(['id' => $row['id']]);
            $folder->timestamps = false;
            $folder->forceFill([
                'parent_id' => is_string($row['parentId'] ?? null) ? $row['parentId'] : null,
                'name' => mb_substr((string) ($row['name'] ?? 'Ordner'), 0, 200),
                'color' => Palette::isColor($row['color'] ?? null) ? $row['color'] : 'blue',
                'icon' => isset($row['icon']) && Palette::icon($row['icon']) !== Palette::DEFAULT_ICON ? $row['icon'] : null,
                'position' => is_numeric($row['order'] ?? null) ? (int) $row['order'] : $index,
                'trashed_with' => is_string($row['trashedWith'] ?? null) ? $row['trashedWith'] : null,
                'created_at' => self::time($row['createdAt'] ?? null) ?? now(),
                'updated_at' => $updated,
                'deleted_at' => self::time($row['deletedAt'] ?? null),
            ])->save();
            $this->summary->folders++;
        }
        // Release references to parents that did not come along.
        $known = Folder::withTrashed()->pluck('id')->flip();
        Folder::withTrashed()->whereNotNull('parent_id')->get(['id', 'parent_id'])
            ->filter(fn ($f) => $f->parent_id !== null && ! $known->has($f->parent_id))
            ->each(fn ($f) => Folder::withTrashed()->whereKey($f->id)->update(['parent_id' => null]));
    }

    /** @param  array<string, mixed>  $data */
    private function labels(array $data): void
    {
        foreach ($data['labels'] ?? [] as $label) {
            $name = Label::normalize((string) $label);
            if ($name !== '') {
                Label::ensure($name);
            }
        }
    }

    /**
     * Images and attachments. Formerly a data URL in the entry, large
     * attachments as a file on the server – those then sit in the ZIP.
     *
     * @param  array<mixed>  $images
     */
    private function files(array $images): void
    {
        $this->uploads->ensureDirectory();
        foreach ($images as $id => $entry) {
            if (! Ids::valid((string) $id) || ! is_array($entry) || StoredFile::whereKey($id)->exists()) {
                continue;
            }
            $isAttachment = is_string($entry['name'] ?? null) && $entry['name'] !== '';
            $bytes = null;
            $mime = (string) ($entry['mime'] ?? 'application/octet-stream');
            if (is_string($entry['data'] ?? null) && preg_match('#^data:([^;,]+)?(;base64)?,#', $entry['data'], $m) === 1) {
                $raw = substr($entry['data'], strlen($m[0]));
                $bytes = ($m[2] ?? '') !== '' ? base64_decode($raw, true) : rawurldecode($raw);
                $mime = $m[1] ?? $mime;
            } elseif (isset($this->zipFiles[$id]) && $this->zip) {
                $bytes = $this->zip->getFromName($this->zipFiles[$id]);
            }
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }
            $file = StoredFile::forceCreate([
                'id' => $id,
                'kind' => $isAttachment ? FileKind::Attachment : FileKind::Image,
                'name' => $isAttachment ? mb_substr($entry['name'], 0, 200) : $id.'.jpg',
                'mime' => $mime,
                'size' => strlen($bytes),
                'received' => strlen($bytes),
                'complete' => true,
                'width' => is_numeric($entry['width'] ?? null) ? (int) $entry['width'] : null,
                'height' => is_numeric($entry['height'] ?? null) ? (int) $entry['height'] : null,
                'owner_id' => Auth::id(),
            ]);
            StoredFile::disk()->put($file->path(), $bytes);
            $this->summary->files++;
        }
    }

    /** @param  array<mixed>  $notes */
    private function notes(array $notes): void
    {
        $folders = Folder::withTrashed()->pluck('id')->flip();
        foreach ($notes as $row) {
            if (! Ids::valid($row['id'] ?? null)) {
                continue;
            }
            $existing = Note::withTrashed()->find($row['id']);
            $updated = self::time($row['updatedAt'] ?? null) ?? now();
            if ($existing && $existing->updated_at && $existing->updated_at->greaterThanOrEqualTo($updated)) {
                $this->summary->skipped++;

                continue;
            }
            $folderId = $row['folderId'] ?? ($row['notebookId'] ?? null);
            $note = $existing ?? (new Note)->forceFill(['id' => $row['id']]);
            $note->timestamps = false;
            $note->forceFill([
                'folder_id' => is_string($folderId) && $folders->has($folderId) ? $folderId : null,
                'title' => mb_substr((string) ($row['title'] ?? ''), 0, 500),
                'markdown' => (string) ($row['markdown'] ?? ''),
                'author' => mb_substr((string) ($row['author'] ?? ''), 0, 40),
                'edited_by' => mb_substr((string) ($row['editedBy'] ?? $row['author'] ?? ''), 0, 40),
                'pinned' => (bool) ($row['pinned'] ?? false),
                'date' => Day::valid($row['date'] ?? null),
                'ai_text_at' => self::time($row['aiTextAt'] ?? null),
                'trashed_with_folder' => is_string($row['trashedWithFolder'] ?? null) ? $row['trashedWithFolder'] : null,
                'created_at' => self::time($row['createdAt'] ?? null) ?? now(),
                'updated_at' => $updated,
                'deleted_at' => self::time($row['deletedAt'] ?? null),
                'revision' => ($existing->revision ?? 0) + 1,
            ]);
            // A PDF document: the file sits in the ZIP.
            $pdf = $row['pdf'] ?? null;
            if (is_array($pdf) && Ids::valid($pdf['fileId'] ?? null)) {
                $fileId = $pdf['fileId'];
                if (! StoredFile::whereKey($fileId)->exists() && isset($this->zipFiles[$fileId]) && $this->zip) {
                    $bytes = $this->zip->getFromName($this->zipFiles[$fileId]);
                    if (is_string($bytes) && $bytes !== '') {
                        $file = StoredFile::forceCreate([
                            'id' => $fileId,
                            'kind' => FileKind::Pdf,
                            'name' => mb_substr((string) ($pdf['name'] ?? 'Dokument.pdf'), 0, 200),
                            'mime' => 'application/pdf',
                            'size' => strlen($bytes),
                            'received' => strlen($bytes),
                            'complete' => true,
                            'owner_id' => Auth::id(),
                        ]);
                        StoredFile::disk()->put($file->path(), $bytes);
                        $this->summary->files++;
                    }
                }
                if (StoredFile::whereKey($fileId)->exists()) {
                    $note->pdf_file_id = $fileId;
                    $note->pdf_pages = (int) ($pdf['pages'] ?? 0);
                }
            }
            $note->saveQuietly();
            $note->syncTags(is_array($row['tags'] ?? null) ? $row['tags'] : []);
            $this->summary->notes++;
        }
    }

    /** @param  array<mixed>  $templates */
    private function templates(array $templates): void
    {
        foreach ($templates as $row) {
            if (! Ids::valid($row['id'] ?? null) || Template::whereKey($row['id'])->exists()) {
                continue;
            }
            Template::forceCreate([
                'id' => $row['id'],
                'name' => mb_substr((string) ($row['name'] ?? 'Vorlage'), 0, 200),
                'title' => (string) ($row['title'] ?? ''),
                'markdown' => (string) ($row['markdown'] ?? ''),
                'tags' => is_array($row['tags'] ?? null) ? array_values(array_filter($row['tags'], 'is_string')) : [],
                'description' => mb_substr((string) ($row['description'] ?? ''), 0, 500),
                'category' => mb_substr((string) ($row['category'] ?? ''), 0, 60),
                'folder' => mb_substr((string) ($row['folder'] ?? ''), 0, 500),
                'structure' => TemplateStructure::clean($row['structure'] ?? null),
                'package' => is_string($row['package'] ?? null) ? mb_substr($row['package'], 0, 120) : null,
                'package_key' => is_string($row['packageKey'] ?? null) ? mb_substr($row['packageKey'], 0, 120) : null,
            ]);
        }
    }

    /** @param  array<mixed>  $versions */
    private function versions(array $versions): void
    {
        $notes = Note::withTrashed()->pluck('id')->flip();
        foreach ($versions as $noteId => $list) {
            if (! $notes->has($noteId) || ! is_array($list)) {
                continue;
            }
            foreach (array_slice($list, 0, $this->versions->maxPerNote()) as $version) {
                $at = self::time($version['at'] ?? null);
                if (! $at || ! is_string($version['markdown'] ?? null)) {
                    continue;
                }
                if (NoteVersion::where('note_id', $noteId)->where('saved_at', $at)->exists()) {
                    continue;
                }
                NoteVersion::create([
                    'note_id' => $noteId,
                    'title' => (string) ($version['title'] ?? ''),
                    'markdown' => $version['markdown'],
                    'saved_at' => $at,
                    'reason' => VersionReason::Import,
                ]);
                $this->summary->versions++;
            }
        }
    }

    /** @param  array<mixed>  $annotations */
    private function annotations(array $annotations): void
    {
        $notes = Note::withTrashed()->pluck('id')->flip();
        foreach ($annotations as $key => $page) {
            $split = strrpos((string) $key, ':');
            if ($split === false || ! is_array($page)) {
                continue;
            }
            $noteId = substr((string) $key, 0, $split);
            $number = (int) substr((string) $key, $split + 1);
            if ($number < 1 || ! $notes->has($noteId)) {
                continue;
            }
            Annotation::updateOrCreate(
                ['note_id' => $noteId, 'page' => $number],
                ['strokes' => is_array($page['strokes'] ?? null) ? $page['strokes'] : [], 'comments' => is_array($page['comments'] ?? null) ? $page['comments'] : []],
            );
            $this->summary->annotations++;
        }
    }

    /**
     * Recognised text from the backup – only for files that have none yet.
     *
     * @param  array<mixed>  $files
     */
    private function pdfText(array $files): void
    {
        foreach ($files as $fileId => $pages) {
            $file = StoredFile::find((string) $fileId);
            if (! $file || ! is_array($pages) || $file->text_status === OcrStatus::Done) {
                continue;
            }
            $rows = [];
            foreach ($pages as $page => $text) {
                if ((int) $page >= 1 && is_string($text)) {
                    $rows[] = ['file_id' => $file->id, 'page' => (int) $page, 'text' => $text];
                }
            }
            if ($rows === []) {
                continue;
            }
            $file->pages()->delete();
            foreach (array_chunk($rows, 50) as $chunk) {
                FilePage::query()->insert($chunk);
            }
            $file->forceFill(['text_status' => OcrStatus::Done, 'text_pages' => count($rows), 'text_error' => null, 'text_at' => now()])->save();
        }
    }
}
