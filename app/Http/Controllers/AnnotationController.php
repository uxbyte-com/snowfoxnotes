<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SaveAnnotationRequest;
use App\Models\Annotation;
use App\Models\Note;
use App\Services\Access\ChecksPolicies;
use Illuminate\Http\JsonResponse;

/**
 * Annotations on PDF pages: fetched all at once, saved page by page – a
 * stroke on page 40 does not rewrite the whole script.
 */
final class AnnotationController extends Controller
{
    use ChecksPolicies;

    public function show(string $id): JsonResponse
    {
        abort_unless(Note::withTrashed()->whereKey($id)->exists(), 404);

        return response()->json([
            'pages' => Annotation::where('note_id', $id)->get()->mapWithKeys(fn (Annotation $annotation): array => [
                $annotation->page => [
                    'strokes' => $annotation->strokes,
                    'comments' => $annotation->comments,
                    'updatedAt' => $annotation->updated_at?->getTimestampMs(),
                ],
            ]),
        ]);
    }

    public function save(SaveAnnotationRequest $request, string $id, int $page): JsonResponse
    {
        $note = Note::find($id);
        abort_unless($note !== null, 404);
        // Drawing on a PDF changes it – not in a folder shared only for reading.
        $this->authorize('update', $note);
        abort_if($request->isTooLarge(), 413, __('Die Seite trägt zu viele Striche.'));

        if ($request->strokes() === [] && $request->comments() === []) {
            Annotation::where('note_id', $id)->where('page', $page)->delete();
        } else {
            Annotation::updateOrCreate(
                ['note_id' => $id, 'page' => $page],
                ['strokes' => $request->strokes(), 'comments' => $request->comments()],
            );
        }

        return response()->json(['ok' => true]);
    }
}
