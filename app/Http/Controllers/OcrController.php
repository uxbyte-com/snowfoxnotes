<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PdfPagesRequest;
use App\Models\StoredFile;
use App\Services\Ocr\BrowserReading;
use App\Services\Ocr\OcrQueue;
use App\Services\Ocr\OcrWorker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reading PDFs in stages. The browser keeps asking while something waits – so
 * shared webspace needs no background service. Each answer is either a file for
 * the browser to read, or a piece of work done here.
 */
final class OcrController extends Controller
{
    /** Seconds one request starts new blocks for. */
    private const SECONDS_PER_STEP = 15.0;

    public function step(Request $request, OcrWorker $worker, OcrQueue $queue, BrowserReading $reading): JsonResponse
    {
        $local = $reading->next($request->boolean('recognises'));
        $step = $local === null ? $worker->work(self::SECONDS_PER_STEP)->toArray() : ['pending' => 0, 'finished' => []];

        return response()->json(['local' => $local, 'more' => $step['pending'] > 0] + array_diff_key($step, ['pending' => true]) + $queue->summary());
    }

    public function pages(PdfPagesRequest $request, string $id, OcrQueue $queue, BrowserReading $reading): JsonResponse
    {
        $file = StoredFile::find($id);
        abort_if($file === null || ! $queue->qualifies($file) || ! $reading->mayRead($file), 404, __('Diese Datei liegt nicht auf dem Server.'));

        if ($request->boolean('unreadable')) {
            $reading->reject($file);

            return response()->json(['finished' => false]);
        }

        /** @var list<array{page:int, text:?string}> $pages */
        $pages = $request->validated('pages');
        $total = $request->validated('total');

        return response()->json(['finished' => $reading->receive($file, $pages, $total === null ? null : (int) $total, $request->boolean('last'))]);
    }
}
