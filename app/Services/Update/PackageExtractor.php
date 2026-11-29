<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Exceptions\UpdateRejected;
use ZipArchive;

/**
 * Unpacks a checked package into the staging directory – every file against
 * its checksum, nothing that is not in the manifest, no paths leading upwards.
 * Protected paths (.env, storage, the database) are skipped.
 */
final class PackageExtractor
{
    private const CHUNK_BYTES = 262144;

    /** Free space needed besides the files: the old version is set aside next to the new one. */
    private const SPARE_BYTES = 50 * 1024 * 1024;

    /** @param  array<string, string>  $checksums  path => SHA-256 from the manifest */
    public function extract(ZipArchive $zip, array $checksums, string $target): void
    {
        $this->assertSpace($zip, $target);
        $seen = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_ends_with($name, '/') || in_array($name, [PackageVerifier::MANIFEST, PackageVerifier::LEGACY_SIGNATURE], true)) {
                continue;
            }
            if (str_starts_with($name, '/') || str_contains($name, '\\') || in_array('..', explode('/', $name), true)) {
                throw new UpdateRejected(__('Unzulässiger Pfad im Paket: :path', ['path' => $name]));
            }
            if (! isset($checksums[$name])) {
                throw new UpdateRejected(__('Datei ohne Eintrag im Manifest: :path', ['path' => $name]));
            }
            $seen[$name] = true;
            if (! self::isProtected($name)) {
                $this->extractFile($zip, $name, $target.'/'.$name, $checksums[$name]);
            }
        }
        foreach (array_keys($checksums) as $name) {
            if (! isset($seen[$name])) {
                throw new UpdateRejected(__('Im Paket fehlt: :path', ['path' => $name]));
            }
        }
        // Empty directories Laravel expects.
        @mkdir($target.'/bootstrap/cache', 0775, true);
    }

    /** What an update never touches. */
    public static function isProtected(string $path): bool
    {
        return $path === '.env'
            || str_starts_with($path, 'storage/')
            || (str_starts_with($path, 'database/') && str_contains(basename($path), '.sqlite'));
    }

    private function extractFile(ZipArchive $zip, string $name, string $path, string $checksum): void
    {
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new UpdateRejected(__('Ordner lässt sich nicht anlegen: :path', ['path' => dirname($name)]));
        }
        $in = $zip->getStream($name);
        $out = fopen($path, 'wb');
        if ($in === false || $out === false) {
            throw new UpdateRejected(__('Datei lässt sich nicht entpacken: :path', ['path' => $name]));
        }
        $hash = hash_init('sha256');
        while (! feof($in)) {
            $chunk = fread($in, self::CHUNK_BYTES);
            if ($chunk === false) {
                break;
            }
            hash_update($hash, $chunk);
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);
        if (! hash_equals($checksum, hash_final($hash))) {
            throw new UpdateRejected(__('Prüfsumme stimmt nicht: :path', ['path' => $name]));
        }
        if ($name === 'artisan') {
            @chmod($path, 0755);
        }
    }

    private function assertSpace(ZipArchive $zip, string $target): void
    {
        $needed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $needed += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $free = @disk_free_space($target);
        // The new version plus the current one that is set aside, plus air.
        if (is_float($free) && $free < $needed * 2 + self::SPARE_BYTES) {
            throw new UpdateRejected(__('Auf dem Server ist nicht genug Platz für das Update.'));
        }
    }
}
