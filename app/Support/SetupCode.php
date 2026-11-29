<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * The invite code for the first account of a fresh instance.
 *
 * Every instance draws its own code, so the sign-in page cannot show it –
 * whoever came first would take the instance. Instead it waits in a file in
 * storage/ for whoever set up the server (FTP or `php artisan
 * notes:invite-code`), and goes once the first account exists.
 */
final class SetupCode
{
    /** Where it is, as the sign-in page names it – the root of the local disk (config/filesystems.php). */
    public const FILE = 'storage/app/private/setup-code.txt';

    private const NAME = 'setup-code.txt';

    public static function publish(string $code): void
    {
        $text = __('Zugangscode für das erste Konto: :code', ['code' => $code])."\n\n"
            .__('Diese Datei verschwindet, sobald das erste Konto angelegt ist.')."\n";
        $disk = Storage::disk('local');
        if ($disk->get(self::NAME) !== $text) {
            $disk->put(self::NAME, $text);
        }
    }

    public static function withdraw(): void
    {
        Storage::disk('local')->delete(self::NAME);
    }
}
