<?php

declare(strict_types=1);

namespace App\Services\Backup;

use App\Enums\BackupInterval;
use App\Enums\FileKind;
use App\Enums\SettingKey;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Settings\InstanceSettings;
use App\Support\ZipStream;
use Closure;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * The instance backs itself up: the same ZIP an admin downloads under
 * "Ganze Instanz" (BackupExport), on the server's own disk, the oldest
 * dropped once there are more than the admin keeps – and a copy away from
 * the server if a WebDAV folder is set (Offsite).
 *
 * Shared webspace has no cron and short time limits, so the archive is
 * written in steps after the responses of ordinary visits (`maybeRun`): each
 * step adds files for a few seconds and remembers where the archive stands.
 * Only the finished archive gets its name – a half-written one is never
 * mistaken for a backup. With cron, `php artisan notes:backup` does it in
 * one go.
 *
 * @phpstan-type Job array{name:string, files:list<string>, index:int, zip:array{entries: list<array{name:string, crc:int, size:int, offset:int, stamp:array{time:int, date:int}}>, offset:int, stamp:array{time:int, date:int}}}
 */
final readonly class AutoBackup
{
    public const PREFIX = 'snowfox-notes-instanz-';

    /** The archive under way and where it stands – both vanish when it is done. */
    private const PARTIAL = '.laufend.zip';

    private const JOB = '.laufend.json';

    private const LOCK = 'auto-backup';

    public function __construct(
        private InstanceSettings $settings,
        private BackupExport $export,
        private Offsite $offsite,
    ) {}

    /** On an ordinary visit: when a backup is due or under way, the next step runs after the response. */
    public function maybeRun(): void
    {
        if ($this->running() || $this->due()) {
            defer(fn () => $this->work((float) config('notes.backup.step_seconds')));
        }
    }

    public function due(): bool
    {
        $interval = $this->settings->backupInterval();
        if ($interval === BackupInterval::Off) {
            return false;
        }
        $problem = $this->problem();
        if ($problem !== null && now()->getTimestamp() - $problem['at'] < (int) config('notes.backup.retry_seconds')) {
            return false;
        }

        return now()->getTimestamp() - $this->doneAt() >= $interval->seconds();
    }

    public function running(): bool
    {
        return is_file($this->path(self::JOB));
    }

    /** "Jetzt sichern": starts one – the following visits carry it on. */
    public function start(): void
    {
        if (! $this->running()) {
            $this->guarded(fn () => $this->begin());
        }
    }

    /**
     * Works on the backup – for `$seconds`, or until it is done when null.
     *
     * @return bool true when a backup was finished
     */
    public function work(?float $seconds): bool
    {
        return $this->guarded(function () use ($seconds): bool {
            if (! $this->running()) {
                $this->begin();
            }

            return $this->step($seconds);
        });
    }

    /**
     * The finished archives, newest first.
     *
     * @return list<array{name:string, size:int, at:int}>
     */
    public function archives(): array
    {
        $paths = glob($this->path(self::PREFIX.'*.zip')) ?: [];
        $archives = array_map(fn (string $path): array => ['name' => basename($path), 'size' => (int) filesize($path), 'at' => (int) filemtime($path)], $paths);
        // The name carries the time to the second – it sorts better than the file time, which a copy may change.
        usort($archives, fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return $archives;
    }

    /** The path of a finished archive – null for anything else, so no name leads out of the directory. */
    public function archive(string $name): ?string
    {
        if (preg_match('/^'.preg_quote(self::PREFIX, '/').'\d{4}-\d{2}-\d{2}-\d{6}\.zip$/', $name) !== 1) {
            return null;
        }
        $path = $this->path($name);

        return is_file($path) ? $path : null;
    }

    public function delete(string $name): void
    {
        $path = $this->archive($name);
        if ($path !== null) {
            @unlink($path);
        }
    }

    /** When the last automatic backup was finished – 0 for never. */
    public function doneAt(): int
    {
        return (int) $this->settings->get(SettingKey::AutoBackupDoneAt, '0');
    }

    /** @return array{at:int, text:string}|null what went wrong last time */
    public function problem(): ?array
    {
        return self::decodedProblem($this->settings->get(SettingKey::AutoBackupProblem));
    }

    /** @return array{at:int, text:string}|null what went wrong with the last copy away from the server */
    public function offsiteProblem(): ?array
    {
        return self::decodedProblem($this->settings->get(SettingKey::OffsiteProblem));
    }

    public function offsiteDoneAt(): int
    {
        return (int) $this->settings->get(SettingKey::OffsiteDoneAt, '0');
    }

    /**
     * How far the archive under way is – files written of all, null when none is.
     *
     * @return array{done:int, total:int}|null
     */
    public function progress(): ?array
    {
        $job = $this->job();

        return $job === null ? null : ['done' => $job['index'], 'total' => count($job['files'])];
    }

    /**
     * Runs `$work` alone – two visits at the same time must not write into
     * the same archive – and with sight of every folder: the backup is the
     * whole instance. What goes wrong is written down, never thrown at a visitor.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T|false
     */
    private function guarded(callable $work): mixed
    {
        $lock = Cache::lock(self::LOCK, 900);
        if (! $lock->get()) {
            return false;
        }
        try {
            return FolderAccess::unrestricted($work);
        } catch (Throwable $error) {
            $this->abandon();
            $this->settings->put(SettingKey::AutoBackupProblem, json_encode(['at' => now()->getTimestamp(), 'text' => mb_substr($error->getMessage() ?: __('Die Sicherung ist fehlgeschlagen.'), 0, 300)]) ?: null);

            return false;
        } finally {
            $lock->release();
        }
    }

    /** A new archive: the read-me and the collection first, then the list of files still to come. */
    private function begin(): void
    {
        if (! is_dir($this->directory()) && ! @mkdir($this->directory(), 0o775, true) && ! is_dir($this->directory())) {
            throw new RuntimeException(__('Der Ordner für Sicherungen ließ sich nicht anlegen.'));
        }
        $files = StoredFile::query()->complete()->whereNotIn('kind', [FileKind::Update, FileKind::Import])->orderBy('created_at')->orderBy('id');
        $json = $this->export->json();
        $needed = (int) $files->sum('size') + strlen($json) + (int) config('notes.files.disk_reserve_bytes');
        $free = @disk_free_space($this->directory());
        if ($free !== false && $needed > $free) {
            throw new RuntimeException(__('Zu wenig Platz auf dem Server für eine Sicherung – lösche alte oder behalte weniger.'));
        }

        $handle = $this->open(0);
        $zip = new ZipStream(self::writer($handle));
        $this->export->writeIntro($zip, $json);
        fclose($handle);
        $this->save([
            'name' => self::PREFIX.now()->format('Y-m-d-His').'.zip',
            'files' => array_values($files->pluck('id')->map(fn (mixed $id): string => (string) $id)->all()),
            'index' => 0,
            'zip' => $zip->state(),
        ]);
    }

    /** Adds files until the time is up; finishes the archive once all are in. */
    private function step(?float $seconds): bool
    {
        $job = $this->job();
        if ($job === null) {
            return false;
        }
        $started = microtime(true);
        $handle = $this->open($job['zip']['offset']);
        $zip = ZipStream::resume($job['zip'], self::writer($handle));
        $total = count($job['files']);
        $first = $job['index'];
        // At least one file per step – a single large one must not stall the backup.
        while ($job['index'] < $total && ($seconds === null || $job['index'] === $first || microtime(true) - $started < $seconds)) {
            $file = StoredFile::find($job['files'][$job['index']]);
            // Deleted since the backup began: it is not missed – the collection no longer knows it either.
            if ($file !== null) {
                $this->export->writeFile($zip, $file);
            }
            $job['index']++;
        }
        if ($job['index'] < $total) {
            fclose($handle);
            $this->save([...$job, 'zip' => $zip->state()]);

            return false;
        }

        $zip->finish();
        fclose($handle);
        if (! @rename($this->path(self::PARTIAL), $this->path($job['name']))) {
            throw new RuntimeException(__('Die fertige Sicherung ließ sich nicht ablegen.'));
        }
        @unlink($this->path(self::JOB));
        $this->settings->put(SettingKey::AutoBackupDoneAt, (string) now()->getTimestamp());
        $this->settings->put(SettingKey::AutoBackupProblem, null);
        $this->copyAway($job['name']);
        $this->prune();

        return true;
    }

    /** The copy away from the server – its failure is noted, but the backup itself stands. */
    private function copyAway(string $name): void
    {
        $target = $this->settings->offsite();
        if ($target === null) {
            return;
        }
        try {
            $this->offsite->upload($target, $this->path($name), $name);
            $this->settings->put(SettingKey::OffsiteDoneAt, (string) now()->getTimestamp());
            $this->settings->put(SettingKey::OffsiteProblem, null);
        } catch (Throwable $error) {
            $this->settings->put(SettingKey::OffsiteProblem, json_encode(['at' => now()->getTimestamp(), 'text' => mb_substr($error->getMessage(), 0, 300)]) ?: null);
        }
    }

    /** Keeps as many as the admin chose – on the server and in the copy away from it. */
    private function prune(): void
    {
        $target = $this->settings->offsite();
        foreach (array_slice($this->archives(), $this->settings->backupsToKeep()) as $old) {
            $this->delete($old['name']);
            if ($target !== null) {
                $this->offsite->delete($target, $old['name']);
            }
        }
    }

    /** Drops an archive under way – after an error it starts afresh next time. */
    private function abandon(): void
    {
        @unlink($this->path(self::PARTIAL));
        @unlink($this->path(self::JOB));
    }

    /**
     * The archive under way, opened at `$offset`: whatever a step that was
     * cut off wrote behind it goes – the saved state knows only what came
     * before.
     *
     * @return resource
     */
    private function open(int $offset)
    {
        // A state that points before the start is broken – better a fresh backup than a guess.
        if ($offset < 0) {
            throw new RuntimeException(__('Die Sicherung ließ sich nicht schreiben.'));
        }
        $handle = fopen($this->path(self::PARTIAL), $offset === 0 ? 'wb' : 'c+b');
        if ($handle === false || ! ftruncate($handle, $offset) || fseek($handle, $offset) !== 0) {
            throw new RuntimeException(__('Die Sicherung ließ sich nicht schreiben.'));
        }

        return $handle;
    }

    /**
     * Appends to the archive – and says so when the disk is full: a backup with a hole is worse than none.
     *
     * @param  resource  $handle
     * @return Closure(string): void
     */
    private static function writer($handle): Closure
    {
        return function (string $bytes) use ($handle): void {
            if (fwrite($handle, $bytes) !== strlen($bytes)) {
                throw new RuntimeException(__('Zu wenig Platz auf dem Server für eine Sicherung – lösche alte oder behalte weniger.'));
            }
        };
    }

    /** @return Job|null */
    private function job(): ?array
    {
        $raw = @file_get_contents($this->path(self::JOB));
        $job = $raw === false ? null : json_decode($raw, true);
        // The archive belongs to the state – without it there is nothing to go on with.
        if (! is_array($job) || ! is_file($this->path(self::PARTIAL))) {
            return null;
        }

        /** @var Job $job */
        return $job;
    }

    /** @param  Job  $job */
    private function save(array $job): void
    {
        // Written aside and moved: a step cut off while saving leaves the previous state, not half of one.
        $temporary = $this->path(self::JOB.'.neu');
        if (@file_put_contents($temporary, json_encode($job, JSON_THROW_ON_ERROR)) === false || ! @rename($temporary, $this->path(self::JOB))) {
            throw new RuntimeException(__('Die Sicherung ließ sich nicht schreiben.'));
        }
    }

    private function directory(): string
    {
        return (string) config('notes.backup.directory');
    }

    private function path(string $name): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.$name;
    }

    /** @return array{at:int, text:string}|null */
    private static function decodedProblem(?string $value): ?array
    {
        $problem = $value !== null ? json_decode($value, true) : null;

        return is_array($problem) && is_int($problem['at'] ?? null) && is_string($problem['text'] ?? null)
            ? ['at' => $problem['at'], 'text' => $problem['text']]
            : null;
    }
}
