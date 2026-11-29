<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ExportFormat;
use App\Http\Requests\NoteSelectionRequest;
use App\Http\Responses\StreamedZip;
use App\Models\Note;
use App\Services\Export\EnexExport;
use App\Services\Export\ExportCollection;
use App\Services\Export\MarkdownExport;
use App\Services\Export\NoteExporter;
use App\Services\Export\PrintMarkdown;
use App\Services\Notes\FolderTree;
use App\Support\ZipStream;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Saving notes – one or several together: Markdown files, or a print view
 * whose print dialog offers "Save as PDF". And all of them, shaped for
 * another app.
 */
final class ExportController extends Controller
{
    public function __construct(private readonly NoteExporter $exporter) {}

    public function markdown(string $id): Response
    {
        return $this->markdownFile(Note::withTrashed()->with('labels')->findOrFail($id), FolderTree::loadWithTrashed());
    }

    /** One note as a file, several as a ZIP. */
    public function markdownMany(NoteSelectionRequest $request): StreamedResponse|Response
    {
        $notes = $request->notes();
        abort_if($notes->isEmpty(), 404);
        $tree = FolderTree::loadWithTrashed();
        if ($notes->count() === 1) {
            return $this->markdownFile($notes->firstOrFail(), $tree);
        }

        return StreamedZip::download('snowfox-notes-'.now()->format('Y-m-d').'.zip', function (ZipStream $zip) use ($notes, $tree): void {
            foreach ($this->exporter->uniqueFileNames($notes) as $name => $note) {
                $zip->addText($name.'.md', $this->exporter->markdown($note, $tree));
            }
        });
    }

    /** Everything the person sees, for another app: a Markdown folder or ENEX files (App\Enums\ExportFormat). */
    public function forApp(ExportFormat $format, MarkdownExport $markdown, EnexExport $enex): StreamedResponse
    {
        // Loaded before the first byte: if this fails, there is an error message instead of half an archive.
        $collection = ExportCollection::load();

        return StreamedZip::download($format->fileName(), fn (ZipStream $zip) => match ($format) {
            ExportFormat::Markdown => $markdown->write($zip, $collection),
            ExportFormat::Evernote => $enex->write($zip, $collection),
        });
    }

    public function print(NoteSelectionRequest $request, PrintMarkdown $printer): View
    {
        $notes = $request->notes();
        abort_if($notes->isEmpty(), 404);
        $tree = FolderTree::loadWithTrashed();

        return view('print', [
            'notes' => $notes->map(fn (Note $note): array => [
                'note' => $note,
                'path' => $tree->path($note->folder_id),
                'html' => $printer->html($note->markdown),
            ]),
        ]);
    }

    private function markdownFile(Note $note, FolderTree $tree): Response
    {
        return response($this->exporter->markdown($note, $tree), 200, [
            'Content-Type' => 'text/markdown; charset=utf-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->exporter->fileName($note).'.md', 'Notiz.md'),
        ]);
    }
}
