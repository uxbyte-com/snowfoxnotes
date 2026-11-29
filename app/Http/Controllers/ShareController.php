<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\FileKind;
use App\Models\StoredFile;
use App\Services\Files\Uploads;
use App\Support\SharedDraft;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * "Teilen an …": the phone's share menu sends a link, a text or files here
 * (the `share_target` of the web app manifest, App\Http\Controllers\PwaController).
 *
 * The request comes from the operating system and carries no CSRF token, so
 * it creates nothing: it keeps a draft (App\Support\SharedDraft) and leads to
 * the page where the person saves it as a note (App\Livewire\ShareTarget).
 * Files are stored right away – they cannot wait in the session; unused ones
 * go with the usual cleanup of files nothing refers to.
 *
 * Has the session run out, the text and the link wait in it through the
 * sign-in; files are left out then – nobody signed in stores anything.
 */
final class ShareController extends Controller
{
    /** Files per share – a phone hands over a handful, not an album. */
    private const MAX_FILES = 10;

    /** Bytes per file, as for uploads in one piece (App\Http\Requests\StoreFileRequest). */
    private const MAX_BYTES = 20 * 1024 * 1024;

    public function __invoke(Request $request, Uploads $uploads): RedirectResponse
    {
        $user = $request->user();
        abort_if($user !== null && ! $user->canWrite(), 403);

        $files = [];
        $skipped = 0;
        foreach (array_slice($user !== null ? $this->uploadedFiles($request) : [], 0, self::MAX_FILES) as $upload) {
            if (! $upload->isValid() || $upload->getSize() > self::MAX_BYTES) {
                $skipped++;

                continue;
            }
            $files[] = $this->store($uploads, $upload)->id;
        }
        $skipped += $user !== null ? max(0, count($this->uploadedFiles($request)) - self::MAX_FILES) : count($this->uploadedFiles($request));

        SharedDraft::put(new SharedDraft(
            title: self::text($request->input('title'), 500),
            text: self::text($request->input('text'), 200_000),
            url: self::text($request->input('url'), 2000),
            files: $files,
            skipped: $skipped,
            signedOut: $user === null,
        ));

        if ($user === null) {
            redirect()->setIntendedUrl(route('share'));

            return redirect()->route('login');
        }

        return redirect()->route('share');
    }

    /** @return list<UploadedFile> */
    private function uploadedFiles(Request $request): array
    {
        $files = $request->file('files');
        $files = is_array($files) ? $files : [$files];

        return array_values(array_filter($files, fn (mixed $file): bool => $file instanceof UploadedFile));
    }

    /** Pictures become images in the text, everything else – PDFs too – an attachment. */
    private function store(Uploads $uploads, UploadedFile $upload): StoredFile
    {
        $size = str_starts_with((string) $upload->getMimeType(), 'image/') ? @getimagesize((string) $upload->getRealPath()) : false;

        return is_array($size)
            ? $uploads->storeUpload($upload, FileKind::Image, $size[0], $size[1])
            : $uploads->storeUpload($upload, FileKind::Attachment);
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }
}
