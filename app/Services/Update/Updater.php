<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Enums\UpdateOperation;
use App\Enums\UpdateStage;
use App\Exceptions\UpdateRejected;
use Throwable;
use ZipArchive;

/**
 * Updates through the settings page – for webspace without SSH.
 *
 * 1. **Check** the package against its manifest (PackageVerifier).
 * 2. **Unpack** into storage/app/update/staged (PackageExtractor).
 * 3. **Swap** by renaming at the end of the request (ReleaseSwap). The
 *    current version moves to storage/app/update/previous and can be brought
 *    back from there.
 *
 * `.env` (keys), the database and `storage/` with the files stay untouched.
 * New migrations run on the next request by themselves (PrepareDatabase).
 */
final readonly class Updater
{
    /** The version outside a release build (config/notes.php) – such a build cannot update itself. */
    public const DEVELOPMENT_VERSION = 'dev';

    /** Release versions start with their build time (`2026-10-15.0930-abc1234`) – sortable as text. */
    private const RELEASE_STAMP = '/^(\d{4}-\d{2}-\d{2}\.\d{4})/';

    public function __construct(
        private UpdateDirectories $directories,
        private PackageVerifier $verifier,
        private PackageExtractor $extractor,
    ) {}

    public function isDevelopmentBuild(): bool
    {
        return $this->version() === self::DEVELOPMENT_VERSION;
    }

    public function version(): string
    {
        return (string) config('notes.version', self::DEVELOPMENT_VERSION);
    }

    /** Can this installation update itself? The reason when not – otherwise null. */
    public function problem(): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return __('Die PHP-Erweiterung zip fehlt.');
        }
        $base = base_path();
        foreach (['', ...ReleaseSwap::DIRECTORIES] as $entry) {
            $path = $entry === '' ? $base : $base.'/'.$entry;
            if (file_exists($path) && ! is_writable($path)) {
                return $entry === ''
                    ? __('PHP darf das Programmverzeichnis nicht ändern. Updates gehen dann nur per FTP.')
                    : __('PHP darf :directory nicht ändern. Updates gehen dann nur per FTP.', ['directory' => $entry.'/']);
            }
        }

        return null;
    }

    /** Checks an uploaded package and unpacks it into the staging directory. */
    public function prepare(string $zipPath): ReleaseInfo
    {
        if (($problem = $this->problem()) !== null) {
            throw new UpdateRejected($problem);
        }
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new UpdateRejected(__('Das ist keine lesbare ZIP-Datei.'));
        }
        $this->directories->remove(UpdateStage::Staged);
        $target = $this->directories->base().'/'.UpdateStage::Staged->value;
        try {
            $manifest = $this->verifier->verify($zip);
            $this->assertNotOlder((string) ($manifest['version'] ?? ''));
            mkdir($target, 0775, true);
            $this->extractor->extract($zip, $manifest['files'], $target);
        } catch (Throwable $error) {
            ReleaseSwap::removeTree($target);
            throw $error instanceof UpdateRejected ? $error : new UpdateRejected($error->getMessage(), $error);
        } finally {
            $zip->close();
        }
        $info = new ReleaseInfo((string) ($manifest['version'] ?? '?'), (string) ($manifest['built'] ?? ''), count($manifest['files']));
        $this->directories->writeInfo(UpdateStage::Staged, $info);

        return $info;
    }

    /**
     * No way back to an older build through an upload: an old package may
     * still carry a fixed bug. Going back is what "Zurück zu …"
     * is for. Versions without a build time (set by hand) are not compared.
     */
    private function assertNotOlder(string $incoming): void
    {
        if (self::isNewer($this->version(), $incoming) === true) {
            throw new UpdateRejected(__('Dieses Paket (:incoming) ist älter als die laufende Fassung (:current). Zurück geht es über „Zurück zu …“ oder per FTP.', [
                'incoming' => $incoming,
                'current' => $this->version(),
            ]));
        }
    }

    /**
     * Is version `$a` newer than `$b`? Compared by build time; null when one of
     * them carries none (a development build, a version set by hand).
     */
    public static function isNewer(string $a, string $b): ?bool
    {
        if (preg_match(self::RELEASE_STAMP, $a, $left) !== 1 || preg_match(self::RELEASE_STAMP, $b, $right) !== 1) {
            return null;
        }

        return strcmp($left[1], $right[1]) > 0;
    }

    public function prepared(): ?ReleaseInfo
    {
        return $this->directories->info(UpdateStage::Staged);
    }

    public function previous(): ?ReleaseInfo
    {
        return $this->directories->info(UpdateStage::Previous);
    }

    public function discard(): void
    {
        $this->directories->remove(UpdateStage::Staged);
    }

    /**
     * Installs the prepared package.
     *
     * Runs at the end of the request (register_shutdown_function): by then
     * Laravel has loaded everything it needs for the response. Swapping in
     * the middle of the request would let the autoloader fetch classes from
     * the new version afterwards – two versions in one request rarely go well.
     */
    public function scheduleApply(): void
    {
        if ($this->prepared() === null) {
            throw new UpdateRejected(__('Es liegt kein geprüftes Paket bereit.'));
        }
        $from = $this->directories->path(UpdateStage::Staged);
        $parkAt = $this->directories->base().'/'.UpdateStage::Previous->value;
        // A previous version under the old name would otherwise linger beside the new one.
        if ($this->directories->path(UpdateStage::Previous) !== $parkAt) {
            $this->directories->remove(UpdateStage::Previous);
        }
        $swap = $this->newSwap();
        $current = $this->currentInfo();
        $operation = $this->operation(UpdateOperation::Update);
        register_shutdown_function(static fn () => $swap->swap($from, $parkAt, $current, $operation));
    }

    /** Brings the previous version back – likewise at the end of the request. */
    public function scheduleRollback(): void
    {
        if ($this->previous() === null) {
            throw new UpdateRejected(__('Es gibt keine vorige Fassung.'));
        }
        $back = $this->directories->path(UpdateStage::Previous);
        $parked = $this->directories->base().'/'.UpdateStage::Rollback->value;
        $swap = $this->newSwap();
        $current = $this->currentInfo();
        $operation = $this->operation(UpdateOperation::Rollback);
        register_shutdown_function(static function () use ($swap, $back, $parked, $current, $operation): void {
            $swap->swap($back, $parked, $current, $operation);
            // What just ran becomes the "previous" version – so going back can be undone too.
            if (is_dir($parked) && ! is_dir($back)) {
                @rename($parked, $back);
                @rename($parked.'.json', $back.'.json');
            }
        });
    }

    public function hasResult(): bool
    {
        return $this->directories->hasResult();
    }

    /** The outcome of the last swap – shown once, then forgotten. */
    public function takeResult(): ?UpdateResult
    {
        return $this->directories->takeResult();
    }

    /** Created now so the class is loaded from the running version, not from the one swapped in. */
    private function newSwap(): ReleaseSwap
    {
        return new ReleaseSwap(base_path(), $this->directories->resultFiles());
    }

    /** @return array{version:string, built:string, files:int} */
    private function currentInfo(): array
    {
        return (new ReleaseInfo($this->version()))->toArray();
    }

    /** @return array{operation:string, label:string} the label keeps earlier releases able to read the result */
    private function operation(UpdateOperation $operation): array
    {
        return ['operation' => $operation->value, 'label' => $operation->legacyLabel()];
    }
}
