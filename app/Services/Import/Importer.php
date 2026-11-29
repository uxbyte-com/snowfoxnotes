<?php

declare(strict_types=1);

namespace App\Services\Import;

use App\Enums\FileKind;
use App\Enums\FolderAudience;
use App\Enums\ImportSource;
use App\Exceptions\ImportRejected;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Access\FolderSharing;
use App\Services\Files\Uploads;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;
use App\Support\Ids;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Notes from other apps – Obsidian, Notion, Evernote (App\Enums\ImportSource).
 *
 * The export arrives as an upload in chunks (FileKind::Import). Then:
 * 1. **prepare** finds out what it is and lists its notes (a reader's plan) –
 *    that is the preview: how many notes, folders, files;
 * 2. **step** imports a few seconds' worth at a time; the browser calls it
 *    until it is done. Webspace ends requests after 30 to 60 seconds, a large
 *    export takes longer than that.
 *
 * Everything lands in a new top-level folder ("Import aus Notion") that only
 * the importing person sees at first: someone's whole Evernote is not for the
 * entire instance unless they share it. Notes keep their dates, links between
 * them point to the new notes, files become images and attachments.
 *
 * The state between steps lives as JSON in a working directory of its own;
 * package and directory go when the import is done, cancelled or a day old.
 */
final readonly class Importer
{
    public function __construct(
        private Notes $notes,
        private Folders $folders,
        private FolderSharing $sharing,
        private Uploads $uploads,
    ) {}

    /** Reads the uploaded export far enough to say what it holds. */
    public function prepare(StoredFile $package, User $user): ImportJob
    {
        if (! $user->canWrite() || $package->kind !== FileKind::Import || ! $package->complete || $package->owner_id !== $user->id) {
            throw new ImportRejected(__('Dieses Paket lässt sich nicht einlesen.'));
        }
        $this->removeStale();
        $id = Ids::make('imp_');
        $workDir = $this->workDir($id);
        File::ensureDirectoryExists($workDir);
        try {
            [$source, $archive] = $this->detect($package->absolutePath(), $workDir);
            $context = new ImportContext($package->absolutePath(), $workDir, $archive);
            $planned = $this->reader($source)->plan($context);
            if ($planned === []) {
                throw new ImportRejected(__('In diesem Export stehen keine Notizen.'));
            }
            if (count($planned) > (int) config('notes.import.max_notes')) {
                throw new ImportRejected(__('Das sind mehr als :max Notizen auf einmal – bitte in Teilen exportieren.', ['max' => (int) config('notes.import.max_notes')]));
            }
            $notePaths = array_flip(array_map(fn (PlannedNote $note): string => $note->path, $planned));
            $job = new ImportJob(
                $id,
                $user->id,
                $source,
                $package->id,
                $planned,
                count(array_unique(array_map(fn (PlannedNote $note): string => implode('/', $note->folder), array_filter($planned, fn (PlannedNote $note): bool => $note->folder !== [])))),
                $archive === null ? 0 : count(array_filter($archive->paths(), fn (string $path): bool => ! isset($notePaths[$path]) && preg_match('/\.(md|markdown|csv|enex)$/i', $path) !== 1)),
            );
            $archive?->close();
            $this->save($job);

            return $job;
        } catch (Throwable $error) {
            File::deleteDirectory($workDir);
            $package->purge();
            throw $error instanceof ImportRejected ? $error : new ImportRejected(__('Das Einlesen ist fehlgeschlagen: :reason', ['reason' => $error->getMessage()]), 422, $error);
        }
    }

    /** Imports for a few seconds and says where it stands. */
    public function step(string $id, User $user, ?float $seconds = null): ImportJob
    {
        $job = $this->find($id, $user) ?? throw new ImportRejected(__('Dieser Import ist nicht mehr da.'));
        if ($job->finished()) {
            $this->discard($job);

            return $job;
        }
        $package = StoredFile::find($job->packageId) ?? throw new ImportRejected(__('Das hochgeladene Paket ist nicht mehr da.'));
        $until = microtime(true) + ($seconds ?? (float) config('notes.import.step_seconds'));
        $workDir = $this->workDir($job->id);
        $archive = $job->source === ImportSource::Evernote && ! self::isZip($package->absolutePath()) ? null : ImportArchive::open($package->absolutePath(), $workDir);
        $context = new ImportContext($package->absolutePath(), $workDir, $archive, $job->notes, $job, $this->uploads);
        $reader = $this->reader($job->source);
        try {
            $job->rootFolderId ??= $this->rootFolder($job->source, $user)->id;
            do {
                $planned = $job->notes[$job->cursor];
                try {
                    $this->import($reader->read($planned, $context), $planned, $job);
                } catch (Throwable $error) {
                    report($error);
                    $job->problem(__('„:title“: :reason', ['title' => $planned->title !== '' ? $planned->title : $planned->path, 'reason' => $error->getMessage()]));
                }
                $job->cursor++;
            } while (! $job->finished() && microtime(true) < $until);
        } finally {
            $archive?->close();
            $this->save($job);
        }
        if ($job->finished()) {
            $this->discard($job);
        }

        return $job;
    }

    /** The person's import with this id – nobody else's. */
    public function find(string $id, User $user): ?ImportJob
    {
        if (! Ids::valid($id)) {
            return null;
        }
        $file = $this->workDir($id).'/job.json';
        $job = is_file($file) ? ImportJob::fromArray((array) json_decode((string) file_get_contents($file), true)) : null;

        return $job !== null && $job->ownerId === $user->id ? $job : null;
    }

    /** The person's latest unfinished import – the page was reloaded or closed in between. */
    public function pending(User $user): ?ImportJob
    {
        $latest = null;
        foreach (glob($this->baseDir().'/imp_*/job.json') ?: [] as $file) {
            $job = $this->find(basename(dirname($file)), $user);
            if ($job !== null && ($latest === null || strcmp($job->id, $latest->id) > 0)) {
                $latest = $job;
            }
        }

        return $latest;
    }

    /** Stops an import – what is in already stays. */
    public function cancel(string $id, User $user): void
    {
        $job = $this->find($id, $user);
        if ($job !== null) {
            $this->discard($job);
        }
    }

    private function import(ImportedNote $imported, PlannedNote $planned, ImportJob $job): void
    {
        // Already there: a step the server cut off before it could note how far it got.
        if (Note::withTrashed()->whereKey($planned->id)->exists()) {
            $job->imported++;

            return;
        }
        $folderId = $this->folders->findOrCreatePath($job->rootFolderId, array_values(array_filter(array_map(fn (string $name): string => trim($name), $planned->folder))));
        $note = $this->notes->create($folderId, $imported->title !== '' ? $imported->title : $planned->title, $imported->markdown, $imported->tags, $planned->id, $imported->date);
        // Into the app's time zone first – Eloquent stores the wall-clock time as it is (App\Support\Milliseconds).
        $time = fn (int $at): Carbon => Carbon::createFromTimestamp($at)->setTimezone((string) config('app.timezone'));
        $created = $imported->createdAt !== null ? $time($imported->createdAt) : null;
        $updated = $imported->updatedAt !== null ? $time($imported->updatedAt) : $created;
        if ($created !== null || $updated !== null) {
            // The dates the note had over there – it is not new, only new here.
            Note::withoutTimestamps(fn () => $note->forceFill(array_filter(['created_at' => $created, 'updated_at' => $updated]))->saveQuietly());
        }
        if ($imported->aiGenerated) {
            $this->notes->markAiText($note);
        }
        $job->imported++;
    }

    /** "Import aus Notion" – a second import of the same kind gets a number. */
    private function rootFolder(ImportSource $source, User $user): Folder
    {
        $name = __('Import aus :source', ['source' => $source->label()]);
        $taken = Folder::query()->roots()->pluck('name')->map(fn (string $n): string => mb_strtolower($n))->flip();
        $candidate = $name;
        for ($n = 2; $taken->has(mb_strtolower($candidate)); $n++) {
            $candidate = $name.' ('.$n.')';
        }
        $folder = $this->folders->create(null, $candidate);
        $this->sharing->update($user, $folder, FolderAudience::Restricted);

        return $folder;
    }

    /**
     * What the upload is: an ENEX file, or a ZIP whose content tells.
     *
     * @return array{0: ImportSource, 1: ?ImportArchive}
     */
    private function detect(string $package, string $workDir): array
    {
        if (! self::isZip($package)) {
            $head = (string) file_get_contents($package, false, null, 0, 4096);
            if (str_contains($head, '<en-export')) {
                return [ImportSource::Evernote, null];
            }
            throw new ImportRejected(__('Das ist kein Export aus Obsidian, Notion oder Evernote.'));
        }
        $archive = ImportArchive::open($package, $workDir);
        $paths = $archive->paths();
        $source = match (true) {
            array_filter($paths, fn (string $path): bool => str_ends_with(strtolower($path), '.enex')) !== [] => ImportSource::Evernote,
            NotionReader::recognizes($archive) => ImportSource::Notion,
            array_filter($paths, fn (string $path): bool => preg_match('/\.(md|markdown)$/i', $path) === 1) !== [] => ImportSource::Obsidian,
            default => null,
        };
        if ($source === null) {
            $archive->close();
            throw new ImportRejected(__('Das ist kein Export aus Obsidian, Notion oder Evernote.'));
        }

        return [$source, $archive];
    }

    private function reader(ImportSource $source): ImportReader
    {
        return app($source->reader());
    }

    private function save(ImportJob $job): void
    {
        file_put_contents($this->workDir($job->id).'/job.json', (string) json_encode($job->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Package and working directory go – what was imported stays. */
    private function discard(ImportJob $job): void
    {
        StoredFile::find($job->packageId)?->purge();
        File::deleteDirectory($this->workDir($job->id));
    }

    /** Imports nobody finished within a day. */
    private function removeStale(): void
    {
        $limit = now()->subHours((int) config('notes.import.keep_hours'))->getTimestamp();
        foreach (glob($this->baseDir().'/imp_*', GLOB_ONLYDIR) ?: [] as $dir) {
            // The state is written after every step – its age is the import's.
            if ((is_file($dir.'/job.json') ? filemtime($dir.'/job.json') : filemtime($dir)) < $limit) {
                File::deleteDirectory($dir);
            }
        }
    }

    private function workDir(string $id): string
    {
        return $this->baseDir().'/'.$id;
    }

    private function baseDir(): string
    {
        return (string) config('notes.import.directory');
    }

    private static function isZip(string $path): bool
    {
        return (string) file_get_contents($path, false, null, 0, 4) === "PK\x03\x04";
    }
}
