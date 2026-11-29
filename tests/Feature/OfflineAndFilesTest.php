<?php

declare(strict_types=1);

use App\Enums\SyncStatus;
use App\Enums\VersionReason;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Files\MediaLibrary;
use App\Services\Notes\Folders;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Notes;
use App\Services\Notes\Versions;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

/**
 * One change as the offline app sends it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function offlineChange(Note $note, array $overrides = []): array
{
    return [
        'id' => $note->id, 'base' => $note->revision, 'title' => $note->title, 'markdown' => $note->markdown,
        'tags' => [], 'folderId' => null, 'created' => false, ...$overrides,
    ];
}

beforeEach(function (): void {
    $this->signIn();
});

it('packs marked notes and whole folders', function (): void {
    $folder = app(Folders::class)->create(null, 'Reise');
    $sub = app(Folders::class)->create($folder->id, 'Tickets');
    $inSub = app(Notes::class)->create($sub->id, 'Zug');
    $single = app(Notes::class)->create(null, 'Einzeln');
    app(Notes::class)->create(null, 'Nicht dabei');

    $response = $this->postJson(route('offline.package'), ['notes' => [$single->id], 'folders' => [$folder->id]])->assertOk();

    expect($response->json('covered'))->toEqualCanonicalizing([$inSub->id, $single->id])
        ->and(collect($response->json('notes'))->firstWhere('id', $inSub->id)['folderPath'])->toBe('Reise › Tickets');
});

it('packs every note for "all offline" and reports the scope', function (): void {
    $folder = app(Folders::class)->create(null, 'Reise');
    app(Notes::class)->create($folder->id, 'Zug');
    app(Notes::class)->create(null, 'Lose');
    app(Notes::class)->create(null, 'Weg')->delete();

    $response = $this->postJson(route('offline.package'), ['all' => true])->assertOk();

    expect($response->json('covered'))->toHaveCount(2)
        ->and($response->json('truncated'))->toBeFalse()
        ->and($response->json('bytes'))->toBe(0);
    $this->getJson(route('offline.scope'))->assertOk()->assertJson(['notes' => 2, 'files' => 0, 'bytes' => 0]);
});

it('applies an offline change when nobody edited in between', function (): void {
    $note = app(Notes::class)->create(null, 'Liste', 'eins');

    $this->postJson(route('offline.sync'), ['changes' => [offlineChange($note, ['markdown' => 'eins zwei'])]])
        ->assertOk()->assertJsonPath('results.0.status', SyncStatus::Applied->value);

    expect($note->fresh()->markdown)->toBe('eins zwei');
});

it('lets the server win a conflict and keeps the offline text in the history', function (): void {
    $note = app(Notes::class)->create(null, 'Liste', 'eins');
    $change = offlineChange($note, ['markdown' => 'eins (unterwegs)']);
    app(Notes::class)->updateContent($note, markdown: 'eins (am Rechner geändert)');

    $this->postJson(route('offline.sync'), ['changes' => [$change]])
        ->assertOk()->assertJsonPath('results.0.status', SyncStatus::Conflict->value);

    expect($note->fresh()->markdown)->toBe('eins (am Rechner geändert)')
        ->and(NoteVersion::where('note_id', $note->id)->where('reason', VersionReason::Offline)->where('markdown', 'eins (unterwegs)')->exists())->toBeTrue();
});

it('creates a note made offline under its own id', function (): void {
    $folder = app(Folders::class)->create(null, 'Reise');

    $this->postJson(route('offline.sync'), ['changes' => [[
        'id' => 'nt_offline123', 'base' => 0, 'title' => 'Unterwegs', 'markdown' => 'Notiz im Zug', 'tags' => ['reise'], 'folderId' => $folder->id, 'created' => true,
    ]]])->assertOk()->assertJsonPath('results.0.status', SyncStatus::Created->value);

    expect(Note::findOrFail('nt_offline123'))
        ->folder_id->toBe($folder->id)
        ->tags()->toBe(['reise']);
});

it('uploads a large file in pieces and serves byte ranges', function (): void {
    $bytes = str_repeat('0123456789', 1000);
    $id = $this->postJson(route('files.begin'), ['kind' => 'attachment', 'name' => 'zahlen.txt', 'mime' => 'text/plain', 'size' => strlen($bytes)])
        ->assertOk()->json('id');
    $send = fn (int $offset, string $piece): TestResponse => $this->call(
        'POST', route('files.part', $id).'?offset='.$offset, [], [], [],
        ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $piece,
    );

    $send(0, substr($bytes, 0, 4000))->assertOk()->assertJson(['received' => 4000, 'complete' => false]);
    // A wrong offset is no error – the server says where to continue.
    $send(100, 'xxx')->assertOk()->assertJson(['received' => 4000]);
    $send(4000, substr($bytes, 4000))->assertOk()->assertJson(['received' => 10000, 'complete' => true]);

    $range = $this->get(route('files.show', $id), ['Range' => 'bytes=10-19'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 10-19/10000');
    expect($range->streamedContent())->toBe('0123456789');
});

it('uploads an image and removes it with the last note using it', function (): void {
    $image = UploadedFile::fake()->image('foto.jpg', 40, 30);
    $id = $this->post(route('files.store'), ['file' => $image, 'kind' => 'image', 'width' => 40, 'height' => 30])->assertCreated()->json('id');
    $note = app(Notes::class)->create(null, 'Mit Bild', '![Foto](bild:'.$id.')');

    $this->travel(2)->hours();
    expect(app(Housekeeping::class)->pruneFiles())->toBe(0);

    app(Notes::class)->deleteForever(Note::withTrashed()->findOrFail($note->id));
    expect(StoredFile::whereKey($id)->exists())->toBeFalse();
});

it('keeps an image that only a stored version still shows', function (): void {
    $image = UploadedFile::fake()->image('foto.jpg', 40, 30);
    $id = $this->post(route('files.store'), ['file' => $image, 'kind' => 'image'])->assertCreated()->json('id');
    $note = app(Notes::class)->create(null, 'Mit Bild', 'Text');
    app(Versions::class)->store($note, 'Mit Bild', '![Foto](bild:'.$id.')', now());

    $this->travel(2)->hours();

    expect(app(Housekeeping::class)->pruneFiles())->toBe(0)
        ->and(StoredFile::whereKey($id)->exists())->toBeTrue();
});

it('marks such an image in the media library and does not let it be cleared away', function (): void {
    $image = UploadedFile::fake()->image('foto.jpg', 40, 30);
    $id = $this->post(route('files.store'), ['file' => $image, 'kind' => 'image'])->assertCreated()->json('id');
    $note = app(Notes::class)->create(null, 'Mit Bild', 'Text');
    app(Versions::class)->store($note, 'Mit Bild', '![Foto](bild:'.$id.')', now());

    $entry = app(MediaLibrary::class)->files()->first(fn (array $entry): bool => $entry['file']->id === $id);
    app(MediaLibrary::class)->remove($id);

    expect($entry)->toBeArray()
        ->and($entry['owner'])->toBeNull()
        ->and($entry['kept'])->toBeTrue()
        ->and(StoredFile::whereKey($id)->exists())->toBeTrue();
});

it('answers a change to a note deleted for good with "missing" and does not bring it back', function (): void {
    $note = app(Notes::class)->create(null, 'Weg', 'alt');
    $change = offlineChange($note, ['markdown' => 'unterwegs']);
    app(Notes::class)->deleteForever($note);

    $this->postJson(route('offline.sync'), ['changes' => [$change]])
        ->assertOk()->assertJsonPath('results.0.status', SyncStatus::Missing->value);

    expect(Note::withTrashed()->whereKey($note->id)->exists())->toBeFalse();
});

it('creates a note made offline only once when the change arrives twice', function (): void {
    $change = ['id' => 'nt_twice1234', 'base' => 0, 'title' => 'Zweimal', 'markdown' => 'Text', 'tags' => [], 'folderId' => null, 'created' => true];

    $this->postJson(route('offline.sync'), ['changes' => [$change]])->assertJsonPath('results.0.status', SyncStatus::Created->value);
    $this->postJson(route('offline.sync'), ['changes' => [$change]])->assertJsonPath('results.0.status', SyncStatus::Applied->value);

    expect(Note::where('title', 'Zweimal')->count())->toBe(1);
});

it('refuses an image upload that is no image', function (): void {
    // A real file: fakes report the type by name, real uploads are judged by their bytes.
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, '<html><script>alert(1)</script></html>');
    $disguised = new UploadedFile($path, 'foto.jpg', 'image/jpeg', null, test: true);

    $this->postJson(route('files.store'), ['file' => $disguised, 'kind' => 'image'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'Das ist kein Bild.']);
});

it('serves attachments as downloads the browser must not sniff', function (): void {
    $id = $this->post(route('files.store'), ['file' => UploadedFile::fake()->createWithContent('seite.html', '<script>alert(1)</script>'), 'kind' => 'attachment'])
        ->assertCreated()->json('id');

    $response = $this->get(route('files.show', $id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;');
});

it('never shows a piecewise "image" inline whose announced type is not a picture', function (): void {
    // The type of a piecewise upload comes from the client – HTML shown inline would run as this app.
    $bytes = '<script>alert(1)</script>';
    $id = $this->postJson(route('files.begin'), ['kind' => 'image', 'name' => 'foto.jpg', 'mime' => 'text/html', 'size' => strlen($bytes)])->json('id');
    $this->call('POST', route('files.part', $id).'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $bytes)
        ->assertOk()->assertJson(['complete' => true]);

    $response = $this->get(route('files.show', $id))->assertOk();

    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment;');
});

it('does not let a finished file be announced again under its id', function (): void {
    $id = $this->postJson(route('files.begin'), ['kind' => 'attachment', 'name' => 'echt.txt', 'mime' => 'text/plain', 'size' => 3])->json('id');
    $this->call('POST', route('files.part', $id).'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'abc')
        ->assertOk();

    // Otherwise the bytes behind someone's image or PDF could be swapped without a trace.
    $this->postJson(route('files.begin'), ['kind' => 'attachment', 'name' => 'falsch.txt', 'mime' => 'text/plain', 'size' => 3, 'id' => $id])
        ->assertStatus(422);

    expect(StoredFile::findOrFail($id))->name->toBe('echt.txt')->complete->toBeTrue();
});

it('refuses more bytes than announced', function (): void {
    $id = $this->postJson(route('files.begin'), ['kind' => 'attachment', 'name' => 'klein.txt', 'mime' => 'text/plain', 'size' => 3])->json('id');

    $this->call('POST', route('files.part', $id).'?offset=0', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'viel zu viel')
        ->assertStatus(422)
        ->assertJson(['error' => 'Es kam mehr an als angekündigt.']);
    expect(StoredFile::findOrFail($id)->received)->toBe(0);
});

it('saves PDF annotations page by page', function (): void {
    $note = app(Notes::class)->create(null, 'Skript');
    $page = fn (int $number, float $x) => $this->postJson(route('annotations.save', [$note->id, $number]), ['strokes' => [['points' => [$x, 0.2, 0.5]]], 'comments' => []]);

    $page(2, 0.1)->assertOk();
    $page(3, 0.7)->assertOk();
    $page(2, 0.4)->assertOk();

    $this->getJson(route('annotations.show', $note->id))
        ->assertOk()
        ->assertJsonPath('pages.2.strokes.0.points.0', 0.4)
        ->assertJsonPath('pages.3.strokes.0.points.0', 0.7);

    // An empty page is removed rather than stored.
    $this->postJson(route('annotations.save', [$note->id, 3]), ['strokes' => [], 'comments' => []])->assertOk();
    $this->getJson(route('annotations.show', $note->id))->assertJsonMissingPath('pages.3');
});

it('lets readers see annotations but not change them', function (): void {
    $note = app(Notes::class)->create(null, 'Skript');
    $this->signIn(User::factory()->reader()->create(['name' => 'Leser']));

    $this->getJson(route('annotations.show', $note->id))->assertOk();
    $this->postJson(route('annotations.save', [$note->id, 1]), ['strokes' => [], 'comments' => []])->assertForbidden();
});
