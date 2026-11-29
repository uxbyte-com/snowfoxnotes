<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Enums\FolderAudience;
use App\Enums\OcrMode;
use App\Enums\OcrStatus;
use App\Livewire\Settings\TextRecognitionPanel;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Access\FolderAccess;
use App\Services\Access\FolderSharing;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;
use App\Services\Ocr\OcrQueue;
use App\Services\Ocr\OcrWorker;
use App\Services\Search\PdfPages;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/*
 * Reading PDFs in the browser. The browser itself is played here by hand: what is
 * checked is what the server hands out, what it accepts, and above all what it
 * lets go to Mistral. The real thing runs in tests/Browser/PdfReadingTest.php.
 */

/** A complete PDF on disk, in a note (or in none, when `$in` is false). */
function readablePdf(TestCase $test, string|false|null $in = null): StoredFile
{
    $bytes = '%PDF-1.4 '.str_repeat('x', 200);
    $id = $test->postJson(route('files.begin'), ['kind' => 'pdf', 'name' => 'Skript.pdf', 'mime' => 'application/pdf', 'size' => strlen($bytes)])->json('id');
    $test->call('POST', route('files.part', $id).'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes)->assertOk();
    if ($in !== false) {
        app(Notes::class)->create($in, 'Skript')->forceFill(['pdf_file_id' => $id, 'pdf_pages' => 3])->save();
    }

    return StoredFile::findOrFail($id);
}

/** @param  array<int, string>  $pages  page => text */
function hand(TestCase $test, StoredFile $file, array $pages, ?int $total = null, bool $last = true): TestResponse
{
    $list = array_map(fn (int $page, string $text): array => ['page' => $page, 'text' => $text], array_keys($pages), $pages);

    return $test->postJson(route('pdf-text.pages', $file->id), ['pages' => $list, 'total' => $total, 'last' => $last]);
}

function askForWork(TestCase $test, bool $recognises = true): TestResponse
{
    return $test->postJson(route('pdf-text.step'), ['recognises' => $recognises])->assertOk();
}

function chooseMistral(): void
{
    app(InstanceSettings::class)->setSecret(AiProvider::Mistral, 'test-key');
    app(InstanceSettings::class)->setOcrMode(OcrMode::Mistral);
}

function useMistral(): void
{
    chooseMistral();
    Http::fake([
        'api.mistral.ai/v1/files' => Http::response(['id' => 'remote-1']),
        'api.mistral.ai/v1/ocr' => fn (Request $request) => Http::response(['pages' => array_map(fn (int $i): array => ['index' => $i, 'markdown' => 'Vom Scan '.($i + 1)], $request['pages'])]),
        'api.mistral.ai/v1/files/*' => Http::response(['deleted' => true]),
    ]);
}

function restrictedFolder(User $owner): Folder
{
    $folder = app(Folders::class)->create(null, 'Privat');
    $folder->forceFill(['owner_id' => $owner->id])->saveQuietly();
    app(FolderSharing::class)->update($owner, $folder, FolderAudience::Restricted, []);
    app(FolderAccess::class)->forget();

    return $folder->refresh();
}

function sentToMistral(): int
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'mistral'))->count();
}

beforeEach(function (): void {
    $this->me = $this->signIn();
});

it('reads a PDF that carries its text without anyone outside', function (): void {
    useMistral();
    $file = readablePdf($this);

    askForWork($this)->assertJsonPath('local.id', $file->id)->assertJsonPath('local.scan', [])->assertJsonPath('local.url', $file->url());
    hand($this, $file, [1 => 'Die Kaution beträgt drei Monatsmieten.', 2 => 'Zweite Seite', 3 => ''], total: 3)->assertJson(['finished' => true]);

    expect($file->fresh())
        ->text_status->toBe(OcrStatus::Done)
        ->text_total->toBe(3)
        ->text_pages->toBe(3)
        ->and(app(Search::class)->matchingIds('Kaution'))->toHaveCount(1)
        ->and(sentToMistral())->toBe(0);
    askForWork($this)->assertJsonPath('local', null)->assertJsonPath('more', false);
});

it('hands the scanned pages to a computer and leaves them out for a phone', function (): void {
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Vorwort', 3 => 'Anhang'], total: 3)->assertJson(['finished' => false]);

    expect($file->fresh()->text_status)->toBe(OcrStatus::Pending);
    askForWork($this, recognises: false)->assertJsonPath('local', null);
    askForWork($this)->assertJsonPath('local.scan', [2]);

    hand($this, $file, [2 => 'Vom Tesseract gelesen'])->assertJson(['finished' => true]);
    expect($file->fresh()->text_status)->toBe(OcrStatus::Done)
        ->and(app(PdfPages::class)->pages($file->id)->all())->toBe([1 => 'Vorwort', 2 => 'Vom Tesseract gelesen', 3 => 'Anhang']);
});

it('makes what a PDF carries searchable while its scans wait', function (): void {
    app(InstanceSettings::class)->setOcrMode(OcrMode::Off);
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Nebenkostenabrechnung'], total: 3);
    $note = Note::where('pdf_file_id', $file->id)->firstOrFail();

    expect($file->fresh()->text_status)->toBe(OcrStatus::Pending)
        ->and(app(Search::class)->matchingIds('Nebenkostenabrechnung'))->toContain($note->id)
        ->and(app(PdfPages::class)->locate($note, 'Nebenkostenabrechnung')['page'] ?? null)->toBe(1)
        ->and(app(OcrQueue::class)->waitingFor($file->fresh()))->toContain('nicht erkannt')
        ->and(app(OcrQueue::class)->hasWork())->toBeFalse();
    askForWork($this)->assertJsonPath('local', null);
});

it('picks the scans up when the admin switches recognition on later', function (): void {
    app(InstanceSettings::class)->setOcrMode(OcrMode::Off);
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Vorwort'], total: 2);

    app(InstanceSettings::class)->setOcrMode(OcrMode::Browser);

    expect(app(OcrQueue::class)->hasWork())->toBeTrue();
    askForWork($this)->assertJsonPath('local.scan', [2]);
});

it('sends only pages without text to Mistral, and keeps the text that is there', function (): void {
    useMistral();
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Vorwort', 3 => 'Anhang'], total: 3);

    askForWork($this)->assertJsonPath('local', null)->assertJsonPath('done', 1);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ocr') && $request['pages'] === [1]);
    expect(app(PdfPages::class)->pages($file->id)->all())->toBe([1 => 'Vorwort', 2 => 'Vom Scan 2', 3 => 'Anhang'])
        ->and($file->fresh()->text_remote)->toBeNull();
});

it('reads an attachment in blocks once its pages are counted', function (): void {
    useMistral();
    $file = readablePdf($this, false);
    app(Notes::class)->create(null, 'Mit Anhang', 'Siehe [Skript](datei:'.$file->id.')');
    hand($this, $file, [], total: 70);

    app(OcrWorker::class)->step($file->fresh() ?? $file);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/ocr') && $request['pages'] === range(0, 29));
    expect($file->fresh()->text_status)->toBe(OcrStatus::Pending);
});

it('never gives Mistral a file nobody has looked at', function (): void {
    useMistral();
    readablePdf($this);

    expect(app(OcrQueue::class)->waiting())->toBe(0)
        ->and(app(OcrWorker::class)->work()->toArray())->toBe(['pending' => 0, 'finished' => []])
        ->and(sentToMistral())->toBe(0);
});

it('never gives Mistral a file no note holds yet', function (): void {
    useMistral();
    $file = readablePdf($this, false);
    hand($this, $file, [], total: 2);

    expect(app(OcrQueue::class)->waiting())->toBe(0);

    // The note arrives – only now it is clear who the file is for.
    app(Notes::class)->create(null, 'Mit Anhang', '[Skript](datei:'.$file->id.')');
    expect(app(OcrQueue::class)->waiting())->toBe(1);
});

it('keeps PDFs of restricted folders away from Mistral and reads them in the browser', function (): void {
    useMistral();
    $folder = restrictedFolder($this->me);
    $subfolder = app(Folders::class)->create($folder->id, 'Unterordner');
    app(FolderAccess::class)->forget();
    $file = readablePdf($this, $subfolder->id);
    hand($this, $file, [1 => 'Vorwort'], total: 2);

    expect(app(OcrQueue::class)->waiting())->toBe(0)
        ->and(app(OcrQueue::class)->waitingFor($file->fresh()))->toContain('an einem Computer');
    askForWork($this)->assertJsonPath('local.scan', [2]);
    expect(sentToMistral())->toBe(0);

    // Unless the admin allows it.
    app(InstanceSettings::class)->setOcrSendsPrivate(true);
    Cache::flush();
    expect(app(OcrQueue::class)->waiting())->toBe(1);
    askForWork($this)->assertJsonPath('local', null)->assertJsonPath('done', 1);
    expect(sentToMistral())->toBeGreaterThan(0);
});

it('treats a file as private as soon as one of its notes is', function (): void {
    useMistral();
    $file = readablePdf($this);
    hand($this, $file, [], total: 1);
    expect(app(OcrQueue::class)->waiting())->toBe(1);

    $folder = restrictedFolder($this->me);
    app(Notes::class)->create($folder->id, 'Kopie', '[Skript](datei:'.$file->id.')');

    expect(app(OcrQueue::class)->waiting())->toBe(0);
});

it('offers a file only to who may open it', function (): void {
    $folder = restrictedFolder($this->me);
    $file = readablePdf($this, $folder->id);

    $stranger = User::factory()->writer()->create();
    $this->actingAs($stranger);
    app(FolderAccess::class)->forget();

    askForWork($this)->assertJsonPath('local', null);
    hand($this, $file, [1 => 'Untergeschoben'], total: 1)->assertNotFound();
    expect($file->fresh()->pages()->count())->toBe(0);
});

it('offers a fresh upload to its uploader only, until a note holds it', function (): void {
    $file = readablePdf($this, false);

    $this->actingAs(User::factory()->writer()->create());
    askForWork($this)->assertJsonPath('local', null);
    hand($this, $file, [1 => 'x'], total: 1)->assertNotFound();

    $this->actingAs($this->me);
    askForWork($this)->assertJsonPath('local.id', $file->id);
});

it('leaves reading to accounts that may write', function (): void {
    $file = readablePdf($this);
    $this->actingAs(User::factory()->reader()->create());

    $this->postJson(route('pdf-text.step'))->assertForbidden();
    hand($this, $file, [1 => 'x'], total: 1)->assertForbidden();
});

it('fills gaps only: what a browser sends never replaces text', function (): void {
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Echter Text'], total: 2);

    hand($this, $file, [1 => 'Untergeschoben', 2 => 'Zweite Seite']);

    expect(app(PdfPages::class)->pages($file->id)->all())->toBe([1 => 'Echter Text', 2 => 'Zweite Seite']);

    // Nor does a finished file take anything any more.
    hand($this, $file, [1 => 'Später'])->assertJson(['finished' => false]);
    expect(app(PdfPages::class)->pages($file->id)[1])->toBe('Echter Text');
});

it('ignores pages beyond the end and holds a browser to the limits', function (): void {
    $file = readablePdf($this);

    hand($this, $file, [1 => 'Eins', 9 => 'Gibt es nicht'], total: 1)->assertJson(['finished' => true]);
    expect(app(PdfPages::class)->pages($file->id)->keys()->all())->toBe([1]);

    $other = readablePdf($this);
    hand($this, $other, array_fill(1, 26, 'x'))->assertUnprocessable();
    hand($this, $other, [1 => str_repeat('x', 200_001)])->assertUnprocessable();
    hand($this, $other, [0 => 'x'])->assertUnprocessable();
    hand($this, $other, [], total: 0)->assertUnprocessable();
    expect($other->fresh()->pages()->count())->toBe(0);
});

it('keeps pages that arrived before the tab went away', function (): void {
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Vorwort'], last: false)->assertJson(['finished' => false]);

    // Nobody finished the pass, so the next browser reads it again – and adds nothing twice.
    askForWork($this)->assertJsonPath('local.id', $file->id)->assertJsonPath('local.scan', []);
    hand($this, $file, [1 => 'Vorwort', 2 => 'Zweite Seite'], total: 2)->assertJson(['finished' => true]);
});

it('marks a PDF no browser can open as failed, and lets it be tried again', function (): void {
    $file = readablePdf($this);

    $this->postJson(route('pdf-text.pages', $file->id), ['pages' => [], 'unreadable' => true])->assertOk();

    expect($file->fresh())
        ->text_status->toBe(OcrStatus::Failed)
        ->text_error->toContain('Passwort');
    askForWork($this)->assertJsonPath('local', null);

    expect(app(OcrQueue::class)->retryFailed())->toBe(1);
    askForWork($this)->assertJsonPath('local.id', $file->id);
});

it('fails a file whose bytes are gone instead of sending browsers after it', function (): void {
    $file = readablePdf($this);
    StoredFile::disk()->delete($file->path());

    askForWork($this)->assertJsonPath('local', null);

    expect($file->fresh()->text_status)->toBe(OcrStatus::Failed);
});

it('gives one file to one browser at a time', function (): void {
    $file = readablePdf($this);
    askForWork($this)->assertJsonPath('local.id', $file->id);

    $this->actingAs(User::factory()->writer()->create());
    askForWork($this)->assertJsonPath('local', null);

    // Gone quiet: someone else takes over.
    $this->travel(4)->minutes();
    askForWork($this)->assertJsonPath('local.id', $file->id);
});

it('stops paying for a file after three requests that never came back', function (): void {
    useMistral();
    $file = readablePdf($this);
    hand($this, $file, [], total: 2);
    $file->forceFill(['text_attempts' => 3])->save();

    $error = app(OcrWorker::class)->work()->toArray()['error'] ?? '';

    expect($error)->toContain('mehrmals')
        ->and($file->fresh()->text_status)->toBe(OcrStatus::Failed)
        ->and(sentToMistral())->toBe(0);

    app(OcrQueue::class)->retryFailed();
    expect($file->fresh()->text_attempts)->toBe(0);
});

it('counts a request the server cuts off', function (): void {
    chooseMistral();
    $file = readablePdf($this);
    hand($this, $file, [], total: 2);
    Http::fake(['api.mistral.ai/*' => fn () => throw new ConnectionException('timed out')]);

    app(OcrWorker::class)->work();

    expect($file->fresh()->text_attempts)->toBe(1)
        ->and($file->fresh()->text_status)->toBe(OcrStatus::Pending)
        ->and(app(OcrQueue::class)->isPaused())->toBeTrue();
});

it('does not hold an outage against the file', function (): void {
    chooseMistral();
    $file = readablePdf($this);
    hand($this, $file, [], total: 2);
    Http::fake(['api.mistral.ai/*' => Http::response(['message' => 'overloaded'], 503)]);

    app(OcrWorker::class)->work();

    expect($file->fresh()->text_attempts)->toBe(0)
        ->and($file->fresh()->text_status)->toBe(OcrStatus::Pending);
});

it('starts over from the first stage when everything is read anew', function (): void {
    $file = readablePdf($this);
    hand($this, $file, [1 => 'Alt'], total: 1);

    expect(app(OcrQueue::class)->redoAll())->toBe(1)
        ->and($file->fresh())
        ->text_status->toBe(OcrStatus::Pending)
        ->text_total->toBeNull()
        ->and($file->fresh()->pages()->count())->toBe(0);
    askForWork($this)->assertJsonPath('local.scan', []);
});

it('keeps text recognition with the browser unless an admin chooses otherwise', function (): void {
    expect(app(InstanceSettings::class)->ocrMode())->toBe(OcrMode::Browser)
        ->and(app(InstanceSettings::class)->ocrSendsPrivate())->toBeFalse();
});

it('keeps an instance with a Mistral key on Mistral after the update', function (): void {
    $migration = require database_path('migrations/2026_11_06_000002_read_pdf_text_in_the_browser.php');
    $migration->down();
    DB::table('app_settings')->insert(['key' => 'secret_mistral', 'value' => 'encrypted']);

    $migration->up();

    expect(DB::table('app_settings')->where('key', 'ocr_mode')->value('value'))->toBe('mistral');
});

it('lets admins choose who reads scans', function (): void {
    Livewire::test(TextRecognitionPanel::class)
        ->assertDontSee('Private Ordner einbeziehen')
        ->call('setMode', 'mistral')
        ->assertSee('Private Ordner einbeziehen')
        ->call('setSendPrivate', true);

    expect(app(InstanceSettings::class)->ocrMode())->toBe(OcrMode::Mistral)
        ->and(app(InstanceSettings::class)->ocrSendsPrivate())->toBeTrue();
});

it('keeps the choice from everyone but admins', function (): void {
    $this->actingAs(User::factory()->writer()->create());

    Livewire::test(TextRecognitionPanel::class)->call('setMode', 'mistral')->assertForbidden();

    expect(app(InstanceSettings::class)->ocrMode())->toBe(OcrMode::Browser);
});
