<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\ZipStream;
use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A ZIP download written while it is being produced – never held in memory or on disk. */
final class StreamedZip
{
    /** @param  Closure(ZipStream): void  $fill  adds the entries */
    public static function download(string $fileName, Closure $fill): StreamedResponse
    {
        return new StreamedResponse(function () use ($fill): void {
            @set_time_limit(0);
            StreamWriter::open();
            $zip = new ZipStream(StreamWriter::write(...));
            $fill($zip);
            $zip->finish();
        }, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Cache-Control' => 'no-store',
            // Otherwise some servers try to compress a stream of unknown length.
            'Content-Encoding' => 'identity',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
