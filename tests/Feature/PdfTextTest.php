<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Enums\OcrMode;
use App\Enums\OcrStatus;
use App\Livewire\Events;
use App\Livewire\NoteEditor;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Assistant\SystemPrompt;
use App\Services\Assistant\ToolRegistry;
use App\Services\Backup\BackupExport;
use App\Services\Backup\LegacyImport;
use App\Services\Notes\Notes;
use App\Services\Notes\PdfNotes;
use App\Services\Ocr\OcrQueue;
use App\Services\Ocr\OcrWorker;
use App\Services\Search\PdfPages;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/*
 * Text recognition in PDFs. Mistral is faked – what is checked is what
 * becomes of its answer here: pages in the database, hits in the search,
 * text for the assistant.
 */

/** Uploads a PDF in one piece; the response carries the file id. */
function uploadInOnePiece(TestCase $test, string $kind, string $name, string $bytes): TestResponse
{
    $id = $test->postJson(route('files.begin'), ['kind' => $kind, 'name' => $name, 'mime' => 'application/pdf', 'size' => strlen($bytes)])->json('id');

    return $test->call('POST', route('files.part', $id).'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes)
        ->assertOk()->assertJson(['id' => $id, 'complete' => true]);
}

/** Uploads a PDF and turns it into a document note. */
function pdfNote(TestCase $test, string $name = 'Mietvertrag.pdf', int $pages = 3): Note
{
    $id = uploadInOnePiece($test, 'pdf', $name, '%PDF-1.4 '.str_repeat('x', 200))
        ->assertJson(['textPending' => true])
        ->json('id');
    $note = app(Notes::class)->create(null, 'Mietvertrag');
    $note->forceFill(['pdf_file_id' => $id, 'pdf_pages' => $pages])->save();
    // As if a browser had been through it and found nothing but scans.
    StoredFile::whereKey($id)->update(['text_total' => $pages]);

    return $note->fresh() ?? $note;
}

/**
 * Fakes Mistral's file and OCR endpoints. `$this->mistralRefuses` and
 * `$this->mistralRejectsKey` switch it to failing from then on.
 *
 * @param  array<int, string>  $pages  markdown per zero-based page
 */
function fakeMistral(TestCase $test, array $pages): void
{
    $test->mistralRefuses = false;
    $test->mistralRejectsKey = false;
    Http::fake([
        'api.mistral.ai/*' => fn () => match (true) {
            $test->mistralRejectsKey => Http::response(['message' => 'Unauthorized'], 401),
            $test->mistralRefuses => Http::response(['message' => 'Document is encrypted'], 422),
            default => null,
        },
        'api.mistral.ai/v1/files' => Http::response(['id' => 'remote-1']),
        'api.mistral.ai/v1/ocr' => function (Request $request) use ($pages) {
            $wanted = $request['pages'] ?? array_keys($pages);

            return Http::response(['pages' => array_map(fn (int $i): array => ['index' => $i, 'markdown' => $pages[$i] ?? ''], $wanted)]);
        },
        'api.mistral.ai/v1/files/*' => Http::response(['deleted' => true]),
    ]);
}

function useMistralFor(string $key = 'test-key'): void
{
    app(InstanceSettings::class)->setSecret(AiProvider::Mistral, $key);
    app(InstanceSettings::class)->setOcrMode(OcrMode::Mistral);
}

function evaluateTool(string $name, array $arguments): string
{
    return app(ToolRegistry::class)->evaluate($name, (string) json_encode($arguments), true);
}

beforeEach(function (): void {
    $this->signIn();
});

it('lets an uploaded PDF wait for recognition and does nothing without a key', function (): void {
    $note = pdfNote($this);

    expect(StoredFile::find($note->pdf_file_id)?->text_status)->toBe(OcrStatus::Pending)
        ->and(app(OcrQueue::class)->waiting())->toBe(0)
        ->and(app(OcrWorker::class)->work()->toArray())->toBe(['pending' => 0, 'finished' => []]);
});

it('puts the recognised text page by page into the search', function (): void {
    useMistralFor();
    $note = pdfNote($this);
    fakeMistral($this, [
        0 => "# Mietvertrag\n\nZwischen Vermieter und Mieter ![img-0.jpeg](img-0.jpeg)",
        1 => 'Die Kaution beträgt drei Monatsmieten.',
        2 => 'Kündigungsfrist: drei Monate zum Monatsende.',
    ]);

    $this->postJson(route('pdf-text.step'))->assertOk()->assertJson(['pending' => 0, 'done' => 1, 'pages' => 3]);

    $file = StoredFile::findOrFail($note->pdf_file_id);
    expect($file->text_status)->toBe(OcrStatus::Done)
        ->and($file->text_remote)->toBeNull()
        ->and(DB::table('file_pages')->where('file_id', $file->id)->where('page', 2)->value('text'))->toBe('Die Kaution beträgt drei Monatsmieten.')
        ->and(app(PdfPages::class)->pages($file->id)[1])->not->toContain('img-0');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ocr') && $request['pages'] === [0, 1, 2] && $request['document']['file_id'] === 'remote-1');

    // Search: finds the PDF by its content and names the page.
    expect(app(Search::class)->matchingIds('Kaution'))->toContain($note->id)
        ->and(app(Search::class)->snippet($note, 'Kaution'))->toStartWith('S. 2: ');

    // Assistant: reads pages selectively.
    expect(evaluateTool('readPdf', ['noteId' => $note->id, 'query' => 'Kündigungsfrist']))->toContain('--- Seite 3 ---')->not->toContain('Seite 2')
        ->and(evaluateTool('readNote', ['noteId' => $note->id]))->toContain('3 Seiten, Text erkannt')->toContain('Kaution')
        ->and(evaluateTool('searchNotes', ['query' => 'Kaution']))->toContain('fundstelle: S. 2')
        ->and(app(SystemPrompt::class)->build($note->id, 2, true))->toContain('Seite 2');
});

it('recognises large PDFs in blocks and does not stop everything on one failure', function (): void {
    useMistralFor();
    $note = pdfNote($this, 'Handbuch.pdf', 70);
    fakeMistral($this, array_fill(0, 70, 'Seite'));

    app(OcrWorker::class)->step(StoredFile::findOrFail($note->pdf_file_id));
    expect(StoredFile::findOrFail($note->pdf_file_id))
        ->text_pages->toBe(30)
        ->text_status->toBe(OcrStatus::Pending)
        ->text_remote->toBe('remote-1');

    app(OcrWorker::class)->work();
    expect(StoredFile::findOrFail($note->pdf_file_id)->text_status)->toBe(OcrStatus::Done)
        ->and(DB::table('file_pages')->where('file_id', $note->pdf_file_id)->count())->toBe(70);

    // Mistral says no: marked as failed, with the reason.
    $other = pdfNote($this, 'Kaputt.pdf', 2);
    $this->mistralRefuses = true;
    expect(app(OcrWorker::class)->work()->toArray()['error'])->toContain('Document is encrypted')
        ->and(StoredFile::find($other->pdf_file_id)?->text_status)->toBe(OcrStatus::Failed)
        ->and(app(OcrQueue::class)->retryFailed())->toBe(1);
});

it('makes a note findable by an attached PDF and removes the pages with the file', function (): void {
    useMistralFor();
    $id = uploadInOnePiece($this, 'attachment', 'Rechnung.pdf', '%PDF-1.4 anhang')->json('id');
    StoredFile::whereKey($id)->update(['text_total' => 1]);
    $note = app(Notes::class)->create(null, 'Reisekosten', 'Siehe [Rechnung.pdf](datei:'.$id.')');
    fakeMistral($this, [0 => 'Hotel Adler, Gesamtbetrag 412 Euro']);

    app(OcrWorker::class)->work();
    expect(app(Search::class)->matchingIds('Gesamtbetrag'))->toContain($note->id)
        ->and(evaluateTool('readNote', ['noteId' => $note->id]))->toContain('fileId: '.$id);

    StoredFile::findOrFail($id)->purge();
    expect(DB::table('file_pages')->where('file_id', $id)->count())->toBe(0);
});

it('carries the recognised text in the backup', function (): void {
    useMistralFor();
    $note = pdfNote($this, 'Vertrag.pdf', 2);
    fakeMistral($this, [0 => 'Erste Seite', 1 => 'Zweite Seite mit Haftung']);
    app(OcrWorker::class)->work();
    $json = app(BackupExport::class)->json();
    expect($json)->toContain('Zweite Seite mit Haftung');

    // Text lost – the backup brings it back without recognising again.
    DB::table('file_pages')->delete();
    StoredFile::query()->update(['text_status' => OcrStatus::Pending, 'text_pages' => 0]);
    app(LegacyImport::class)->fromJson($json);

    expect(StoredFile::find($note->pdf_file_id)?->text_status)->toBe(OcrStatus::Done)
        ->and(app(PdfPages::class)->pages((string) $note->pdf_file_id)[2])->toBe('Zweite Seite mit Haftung')
        ->and(app(Search::class)->matchingIds('Haftung'))->toContain($note->id);
});

it('collects remarks, creates and links notes for a PDF', function (): void {
    $pdf = pdfNote($this, 'Studie.pdf', 12);
    $editor = Livewire::test(NoteEditor::class, ['note' => $pdf->id]);

    // Remarks are gathered in one companion note.
    $editor->call('addPdfRemark', 'Methode wirkt schwach', 4)->call('addPdfRemark', 'Gute Grafik', 7);
    $companion = app(PdfNotes::class)->companion($pdf);
    expect($companion->title)->toBe('Gedanken zu Mietvertrag')
        ->and($companion->markdown)->toContain("**S. 4** – Methode wirkt schwach\n\n**S. 7** – Gute Grafik")
        ->and(Note::where('markdown', 'like', 'Gedanken zu%')->count())->toBe(1);

    // A new note from the visible page; an existing one is linked once.
    $editor->call('newPdfNote', 9)->assertDispatched(Events::OPEN_NOTE);
    $other = app(Notes::class)->create(null, 'Literatur', 'Liste');
    $editor->call('linkPdfNote', $other->id, 2)->call('linkPdfNote', $other->id, 3);
    expect(substr_count((string) $other->fresh()?->markdown, '[['.$pdf->id.'|'))->toBe(1);

    $related = app(PdfNotes::class)->related($pdf->fresh() ?? $pdf);
    expect($related)->toHaveCount(3)
        ->and($related[0]['companion'])->toBeTrue()
        ->and($related[0]['pages'])->toBe([4, 7])
        ->and($related->firstWhere('id', $other->id)['pages'])->toBe([2]);
    $editor->assertSee('Notizen zu diesem PDF')->assertSee('Literatur');
});

it('keeps the PDF waiting and pauses on a rejected key', function (): void {
    useMistralFor('falsch');
    $note = pdfNote($this);
    fakeMistral($this, [0 => 'x']);
    $this->mistralRejectsKey = true;

    expect(app(OcrWorker::class)->work()->toArray()['error'])->toBe('Mistral lehnt den Schlüssel ab.')
        ->and(StoredFile::find($note->pdf_file_id)?->text_status)->toBe(OcrStatus::Pending)
        ->and(app(OcrQueue::class)->isPaused())->toBeTrue()
        ->and(app(OcrQueue::class)->waiting())->toBe(0);

    // A new key: it carries on.
    $this->mistralRejectsKey = false;
    app(OcrQueue::class)->resume();
    app(OcrWorker::class)->work();
    expect(StoredFile::find($note->pdf_file_id)?->text_status)->toBe(OcrStatus::Done);
});
