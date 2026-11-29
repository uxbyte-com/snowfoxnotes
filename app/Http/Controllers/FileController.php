<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\FileKind;
use App\Http\Requests\BeginUploadRequest;
use App\Http\Requests\StoreFileRequest;
use App\Http\Resources\StoredFileResource;
use App\Models\StoredFile;
use App\Services\Access\FolderAccess;
use App\Services\Files\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Files in and out.
 *
 * Small files (scaled-down images) arrive in one go, large ones in chunks –
 * raw in the body, not as a form: then only post_max_size applies and not
 * upload_max_filesize on top.
 */
final class FileController extends Controller
{
    /**
     * Only these are shown in the browser. The type comes from the client, and
     * anything else inline – HTML, SVG – would run as a page of this app.
     */
    private const INLINE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'application/pdf'];

    public function __construct(private readonly Uploads $uploads) {}

    /** Delivers the file – partially when asked for a range (pdf.js fetches pages one by one). */
    public function show(string $id): BinaryFileResponse
    {
        $file = StoredFile::find($id);
        // Update packages carry an .env with keys, imports someone's whole other app – they never go out.
        // A file of a note the person may not see does not exist for them either (App\Services\Access\FolderAccess).
        if ($file === null || ! $file->complete || $file->kind->isPackage() || ! StoredFile::disk()->exists($file->path()) || ! app(FolderAccess::class)->canSeeFile($file->id)) {
            abort(404, __('Diese Datei liegt nicht auf dem Server.'));
        }
        $inline = ($file->isImage() || $file->kind === FileKind::Pdf)
            && in_array(strtolower((string) $file->mime), self::INLINE_TYPES, true);

        return response()->file($file->absolutePath(), [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            // Files never change – a new version gets a new id.
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $file->name ?: __('Datei'),
                __('Datei'),
            ),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(StoreFileRequest $request): StoredFileResource
    {
        return new StoredFileResource($this->uploads->storeUpload(
            $request->upload(),
            $request->kind(),
            $request->integer('width') ?: null,
            $request->integer('height') ?: null,
        ));
    }

    public function begin(BeginUploadRequest $request): JsonResponse
    {
        $file = $this->uploads->begin(
            $request->kind(),
            $request->string('name')->toString(),
            $request->string('mime')->toString(),
            $request->integer('size'),
            $request->input('id'),
        );

        return response()->json(['id' => $file->id, 'received' => 0]);
    }

    /** Appends the request body at `?offset=` – a wrong offset answers with what has arrived so far. */
    public function part(Request $request, string $id): JsonResponse
    {
        $file = StoredFile::find($id);
        if ($file === null) {
            return response()->json(['error' => __('Diese Datei wurde nicht angemeldet.')], 404);
        }
        $result = $this->uploads->append($file, $request->integer('offset', -1), $request->getContent());

        return response()->json($result + ($result['complete'] ? (new StoredFileResource($file))->resolve($request) : []));
    }

    /** How far one's own upload got – for resuming it. Other people's files are none of the asker's business. */
    public function status(string $id): JsonResponse
    {
        $file = StoredFile::find($id);
        if ($file !== null && ! Uploads::ownedByCurrentUser($file)) {
            $file = null;
        }

        return response()->json($file
            ? ['exists' => true, 'received' => $file->received, 'size' => $file->size, 'complete' => $file->complete]
            : ['exists' => false, 'received' => 0, 'complete' => false]);
    }
}
