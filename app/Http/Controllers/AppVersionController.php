<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Update\Updater;
use Illuminate\Http\JsonResponse;

/** Which version runs – the browser asks after an update until it changes. */
final class AppVersionController extends Controller
{
    public function __invoke(Updater $updater): JsonResponse
    {
        return response()->json(['version' => $updater->version()])->header('Cache-Control', 'no-store');
    }
}
