<?php

declare(strict_types=1);

namespace App\Services\Update;

use App\Exceptions\UpdateRejected;
use ZipArchive;

/**
 * Reads the manifest of an update package.
 *
 * The package carries UPDATE-MANIFEST.json: version, build time and every
 * file with its SHA-256. The checksums catch a broken or incomplete upload,
 * not a forged package – updates are not signed, so whoever may install them
 * (admins) can install any code.
 */
final class PackageVerifier
{
    public const MANIFEST = 'UPDATE-MANIFEST.json';

    /** Signature file of earlier, signed releases – ignored when such a package comes along. */
    public const LEGACY_SIGNATURE = 'UPDATE-SIGNATUR';

    private const APP = 'notizen';

    /** @return array{version?:mixed, built?:mixed, files:array<string, string>} the manifest */
    public function verify(ZipArchive $zip): array
    {
        $manifestJson = $zip->getFromName(self::MANIFEST);
        if (! is_string($manifestJson)) {
            throw new UpdateRejected(__('Im Paket fehlt :file. Pakete für Updates baut scripts/build-release.sh.', ['file' => self::MANIFEST]));
        }
        $manifest = json_decode($manifestJson, true);
        if (! is_array($manifest) || ($manifest['app'] ?? null) !== self::APP || ! is_array($manifest['files'] ?? null)) {
            throw new UpdateRejected(__('Das ist kein Update-Paket von Snowfox Notes – das Manifest ist unvollständig.'));
        }

        /** @var array{version?:mixed, built?:mixed, files:array<string, string>} */
        return $manifest;
    }
}
