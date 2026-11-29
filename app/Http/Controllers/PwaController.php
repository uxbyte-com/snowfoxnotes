<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Settings\Branding;
use App\Support\AppIcons;
use App\Support\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * What makes the app installable: a manifest per icon colour (Android takes
 * the icon from there) and the service worker.
 */
final class PwaController extends Controller
{
    public function manifest(Branding $branding, string $color): JsonResponse
    {
        abort_unless(AppIcons::exists($color), 404);
        $icon = fn (string $name) => AppIcons::asset($name.'-'.$color.'.png', $color);

        return response()->json([
            // The instance's name (Einstellungen → Auftritt) – what Android writes under the icon.
            'name' => $branding->name(),
            'short_name' => mb_substr($branding->name(), 0, 20),
            'description' => __('Own your notes – Ordner, Labels und Notizen auf deinem eigenen Server.'),
            'lang' => Locale::current()->value,
            'dir' => 'ltr',
            'id' => url('/'),
            'start_url' => url('/'),
            'scope' => url('/').'/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'categories' => ['productivity', 'utilities'],
            // Shows the app in the phone's share menu (Android; Apple does not support it) – App\Http\Controllers\ShareController.
            'share_target' => [
                'action' => route('share.receive'),
                'method' => 'POST',
                'enctype' => 'multipart/form-data',
                'params' => [
                    'title' => 'title',
                    'text' => 'text',
                    'url' => 'url',
                    'files' => [['name' => 'files', 'accept' => ['image/*', 'application/pdf', 'text/*', '*/*']]],
                ],
            ],
            'icons' => [
                ['src' => $icon('icon-192'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => $icon('icon-512'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => $icon('icon-maskable-512'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /**
     * The service worker, served from the app root – only then may it control
     * every page below, in a sub-directory too. It is built by
     * `vite build --config vite.sw.config.ts` into public/build/sw.js.
     */
    public function serviceWorker(): Response
    {
        $built = public_path('build/sw.js');
        abort_unless(is_file($built), 404);

        // New app version → new worker → the old cache is replaced.
        $manifest = public_path('build/manifest.json');
        $version = is_file($manifest) ? substr(md5_file($manifest) ?: '', 0, 12) : 'dev';
        $script = str_replace(['__VERSION__', '__BASE__'], [$version, rtrim(url('/'), '/')], (string) file_get_contents($built));

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}
