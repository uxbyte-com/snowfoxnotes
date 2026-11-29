<?php

declare(strict_types=1);

namespace App\Services\Update;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Prepares a release package for updates through the settings page
 * (scripts/build-release.sh calls `php artisan release:manifest`).
 *
 * 1. Hard-codes the version into the package's config/notes.php.
 * 2. Writes UPDATE-MANIFEST.json – every file with its SHA-256, which
 *    PackageVerifier and PackageExtractor check on upload.
 */
final class ReleaseManifest
{
    private const APP = 'notizen';

    /** @return int number of files listed */
    public function write(string $stage, string $version): int
    {
        $stage = rtrim((string) realpath($stage), '/');
        if ($stage === '' || ! is_dir($stage)) {
            throw new RuntimeException(__('Paketordner nicht gefunden.'));
        }
        $this->patchConfig($stage, $version);

        $files = $this->checksums($stage);
        file_put_contents($stage.'/'.PackageVerifier::MANIFEST, (string) json_encode([
            'app' => self::APP,
            'version' => $version,
            'built' => gmdate('c'),
            'files' => $files,
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return count($files);
    }

    /** The version goes into the package – only that line; everything else stays as in the source. */
    private function patchConfig(string $stage, string $version): void
    {
        $configFile = $stage.'/config/notes.php';
        $config = (string) file_get_contents($configFile);
        $patched = preg_replace("/'version' => env\\([^\\n]*\\),/", "'version' => ".var_export($version, true).',', $config, 1, $replaced);
        if ($patched === null || $replaced !== 1) {
            throw new RuntimeException(__('config/notes.php hat nicht die erwartete Zeile für version.'));
        }
        file_put_contents(
            $configFile,
            "<?php\n\n// The version was written by the build (php artisan release:manifest) – do not edit by hand.\n".substr($patched, strlen("<?php\n")),
        );
    }

    /** @return array<string, string> relative path => SHA-256, sorted */
    private function checksums(string $stage): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            // Always with `/` – the ZIP stores it so, also when the package is built on Windows.
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($stage) + 1));
            if ($file->isFile() && $path !== PackageVerifier::MANIFEST) {
                $files[$path] = (string) hash_file('sha256', $file->getPathname());
            }
        }
        ksort($files);

        return $files;
    }
}
