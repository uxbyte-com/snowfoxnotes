<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\StreamedZip;
use App\Services\Access\FolderAccess;
use App\Services\Backup\AutoBackup;
use App\Services\Backup\BackupExport;
use App\Settings\InstanceSettings;
use App\Support\ZipStream;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The backup as a ZIP download. Everyone who writes gets what they may see;
 * admins can also back up the whole instance – private folders of every
 * account included (App\Services\Access\FolderAccess). That one is noted,
 * with when and by whom, under Einstellungen → Sichern und Einlesen.
 */
final class BackupController extends Controller
{
    public function download(BackupExport $backup): StreamedResponse
    {
        // Before the first byte: if this fails, there is an error message instead of half an archive.
        $json = $backup->json();

        return StreamedZip::download($backup->fileName(), fn (ZipStream $zip) => $backup->write($zip, $json));
    }

    public function instance(Request $request, BackupExport $backup, InstanceSettings $settings): StreamedResponse
    {
        $json = FolderAccess::unrestricted(fn (): string => $backup->json());
        $settings->markFullBackup((string) $request->user()?->name);

        // The archive is written later, while it streams – unrestricted there too.
        return StreamedZip::download(
            $backup->fileName(instance: true),
            fn (ZipStream $zip) => FolderAccess::unrestricted(fn () => $backup->write($zip, $json)),
        );
    }

    /** An automatic backup as it lies on the server – only finished ones, by their exact name. */
    public function archive(AutoBackup $backups, string $name): BinaryFileResponse
    {
        $path = $backups->archive($name);
        abort_if($path === null, 404);

        return response()->download($path, $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    }
}
