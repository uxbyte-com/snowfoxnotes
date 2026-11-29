<?php

declare(strict_types=1);

use App\Enums\FileKind;
use App\Enums\OcrStatus;
use App\Models\FilePage;
use App\Models\Note;
use App\Models\StoredFile;
use App\Services\Files\Uploads;

/*
 * The real thing: pdf.js and Tesseract in Chromium, on a PDF with one page of
 * text, one scan and one empty page (tests/fixtures/text-scan-empty.pdf).
 */

function pdfWithScan(): StoredFile
{
    $bytes = (string) file_get_contents(base_path('tests/fixtures/text-scan-empty.pdf'));
    $uploads = app(Uploads::class);
    $file = $uploads->begin(FileKind::Pdf, 'Mietvertrag.pdf', 'application/pdf', strlen($bytes));
    $uploads->append($file, 0, $bytes);
    Note::factory()->create(['title' => 'Mietvertrag', 'pdf_file_id' => $file->id, 'pdf_pages' => 3]);

    return $file->refresh();
}

beforeEach(function (): void {
    signIn();
});

it('reads the text a PDF carries and recognises its scan in the browser', function (): void {
    $file = pdfWithScan();

    $page = withoutTour(visit('/'));

    eventually($page, fn (): bool => $file->fresh()?->text_status === OcrStatus::Done, 60.0);

    $text = FilePage::where('file_id', $file->id)->orderBy('page')->pluck('text', 'page');
    expect($text[1])->toContain('Nebenkostenabrechnung')
        ->and($text[2])->toContain('Kaution')->toContain('Monatsmieten')
        ->and($text[3])->toBe('');
    $page->assertNoJavaScriptErrors();
});
