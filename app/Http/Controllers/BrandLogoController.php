<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Settings\Branding;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The instance's logo (Einstellungen → Auftritt) – without sign-in, the
 * sign-in page shows it. The stamp in the address changes with every new
 * logo, so the file may stay in any cache for good.
 */
final class BrandLogoController extends Controller
{
    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __invoke(Branding $branding, string $stamp): Response
    {
        $path = $branding->logoPath();
        abort_if($path === null || $stamp !== $branding->logoStamp() || ! Storage::disk('local')->exists($path), 404);

        return response((string) Storage::disk('local')->get($path), 200, [
            'Content-Type' => self::TYPES[explode('-', $stamp)[0]],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
