<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Enums\FileKind;
use App\Exceptions\UploadRejected;
use App\Models\FilePage;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Ocr\OcrQueue;
use App\Support\Format;
use App\Support\Ids;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Images, attachments and PDFs on disk.
 *
 * Uploads arrive **in chunks**: PHP on shared webspace often accepts only
 * 8 MB per request, and nothing can be changed about that there. Small chunks
 * get through everywhere. An interrupted upload continues exactly where it
 * stopped – the offset has to match.
 */
final readonly class Uploads
{
    public function __construct(private OcrQueue $ocr) {}

    /** A small file in one go – images the browser has already scaled down. */
    public function storeUpload(UploadedFile $upload, FileKind $kind, ?int $width = null, ?int $height = null): StoredFile
    {
        $this->ensureDirectory();
        $size = (int) $upload->getSize();
        $file = StoredFile::forceCreate([
            'id' => Ids::make($kind->idPrefix()),
            'kind' => $kind,
            'name' => mb_substr($upload->getClientOriginalName() ?: __('Datei'), 0, 200),
            'mime' => $upload->getMimeType() ?: 'application/octet-stream',
            'size' => $size,
            'received' => $size,
            'complete' => true,
            'width' => $width,
            'height' => $height,
            'owner_id' => Auth::id(),
        ]);
        StoredFile::disk()->putFileAs((string) config('notes.files.directory'), $upload, $file->id.'.bin');
        $this->ocr->enqueue($file);

        return $file;
    }

    /**
     * Announces a file. The id may come from the client – then it already
     * stands in the text before the first byte arrives.
     */
    public function begin(FileKind $kind, string $name, string $mime, int $size, ?string $id = null): StoredFile
    {
        if ($id !== null && ! Ids::valid($id)) {
            throw new UploadRejected(__('Ungültige Kennung.'));
        }
        if ($size <= 0 || $size > $this->maxBytes()) {
            throw new UploadRejected(__('Die Datei ist zu groß.'));
        }
        $this->ensureDirectory();
        $this->assertSpaceFor($size);

        $id ??= Ids::make($kind->idPrefix());
        $existing = StoredFile::find($id);
        // Only one's own unfinished upload may start over – otherwise anyone could
        // swap the bytes behind someone else's image, PDF or update package.
        if ($existing !== null && ($existing->complete || ! self::ownedByCurrentUser($existing))) {
            throw new UploadRejected(__('Diese Kennung ist bereits vergeben.'));
        }
        // A new attempt starts from scratch – otherwise half an upload would hang around forever.
        $existing?->purge();

        return StoredFile::forceCreate([
            'id' => $id,
            'kind' => $kind,
            // Slashes would break the download header; control characters have no place in a name.
            'name' => mb_substr((preg_replace('#[/\\\\\x00-\x1F\x7F]+#u', '_', $name) ?? '') ?: __('Datei'), 0, 200),
            'mime' => preg_match('#^[\w.+-]+/[\w.+-]+$#', $mime) === 1 ? mb_substr($mime, 0, 120) : 'application/octet-stream',
            'size' => $size,
            'received' => 0,
            'complete' => false,
            'owner_id' => Auth::id(),
        ]);
    }

    /**
     * @return array{received:int, complete:bool}
     */
    public function append(StoredFile $file, int $offset, string $bytes): array
    {
        if (! self::ownedByCurrentUser($file)) {
            throw new UploadRejected(__('Diese Datei wurde von jemand anderem angemeldet.'));
        }
        if ($file->complete) {
            throw new UploadRejected(__('Diese Datei ist bereits vollständig.'));
        }
        if ($offset !== $file->received) {
            // Not an error: the client can continue from here.
            return ['received' => $file->received, 'complete' => false];
        }
        if ($file->received + strlen($bytes) > $file->size) {
            throw new UploadRejected(__('Es kam mehr an als angekündigt.'));
        }
        // Written at the offset, not appended: a chunk resent after a lost
        // answer can arrive twice, and then it lands on itself.
        $handle = fopen($file->absolutePath(), 'cb');
        if ($handle === false) {
            throw new UploadRejected(__('Die Datei lässt sich nicht schreiben.'));
        }
        $written = fseek($handle, $offset) === 0 ? fwrite($handle, $bytes) : false;
        fclose($handle);
        if ($written !== strlen($bytes)) {
            throw new UploadRejected(__('Die Datei lässt sich nicht schreiben.'));
        }

        $file->received += strlen($bytes);
        $file->complete = $file->received === $file->size;
        $file->save();
        if ($file->complete) {
            $this->ocr->enqueue($file);
        }

        return ['received' => $file->received, 'complete' => $file->complete];
    }

    /**
     * A copy of its own of the PDF file, for a duplicated note.
     *
     * @return array{pdf_file_id?:string, pdf_pages?:int|null}
     */
    public function copyPdfFor(Note $original): array
    {
        $source = $original->pdf;
        if ($source === null || ! $source->complete) {
            return [];
        }
        $copy = $source->replicate();
        $copy->id = Ids::make(FileKind::Pdf->idPrefix());
        $copy->text_remote = null;
        $copy->save();
        StoredFile::disk()->copy($source->path(), $copy->path());
        // The recognised text comes along – no paying twice.
        FilePage::query()->insertUsing(
            ['file_id', 'page', 'text'],
            FilePage::query()->where('file_id', $source->id)->selectRaw('?, page, text', [$copy->id]),
        );

        return ['pdf_file_id' => $copy->id, 'pdf_pages' => $original->pdf_pages];
    }

    /** @return array{count:int, used:int, free:int|null, maxFile:int} */
    public function usage(): array
    {
        $this->ensureDirectory();

        return [
            'count' => StoredFile::query()->count(),
            'used' => (int) StoredFile::query()->sum('received'),
            'free' => $this->freeBytes(),
            'maxFile' => $this->maxBytes(),
        ];
    }

    public static function ownedByCurrentUser(StoredFile $file): bool
    {
        return $file->owner_id !== null && (string) $file->owner_id === (string) Auth::id();
    }

    public function ensureDirectory(): void
    {
        StoredFile::disk()->makeDirectory((string) config('notes.files.directory'));
    }

    private function maxBytes(): int
    {
        return (int) config('notes.files.max_bytes');
    }

    private function freeBytes(): ?int
    {
        $free = @disk_free_space(StoredFile::disk()->path((string) config('notes.files.directory')));

        return is_float($free) && $free > 0 ? (int) $free : null;
    }

    /**
     * Asks first whether it fits at all. Otherwise the upload would break off
     * somewhere in the middle – with a message nobody reads as "out of space".
     */
    public function assertSpaceFor(int $size): void
    {
        $free = $this->freeBytes();
        if ($free !== null && $size + (int) config('notes.files.disk_reserve_bytes') > $free) {
            throw new UploadRejected(__('Auf dem Server ist nicht genug Platz: :free frei, :needed gebraucht.', [
                'free' => Format::bytes($free),
                'needed' => Format::bytes($size),
            ]));
        }
    }
}
