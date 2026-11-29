<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\OfflinePackageRequest;
use App\Http\Requests\OfflineSyncRequest;
use App\Services\Offline\OfflinePackageBuilder;
use App\Services\Offline\OfflineSync;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * "Offline verfügbar".
 *
 * The server stays authoritative. A device fetches a copy of the notes it
 * marked for the road here, and later delivers what was written without a
 * connection.
 */
final class OfflineController extends Controller
{
    public function __construct(private readonly OfflinePackageBuilder $packages) {}

    /** The offline view. The service worker keeps it in its cache. */
    public function shell(): View
    {
        return view('offline');
    }

    public function package(OfflinePackageRequest $request): JsonResponse
    {
        return response()->json($this->packages->build($request->noteIds(), $request->folderIds(), $request->boolean('all')));
    }

    public function scope(): JsonResponse
    {
        return response()->json($this->packages->scope());
    }

    public function sync(OfflineSyncRequest $request, OfflineSync $sync): JsonResponse
    {
        return response()->json(['results' => $sync->apply($request->changes())]);
    }
}
