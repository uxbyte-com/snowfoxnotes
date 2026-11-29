<?php

declare(strict_types=1);

use App\Livewire\ShareTarget;
use App\Models\Folder;
use App\Models\Note;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/*
 * "Teilen an …": the share menu of the phone posts here (share_target in the
 * manifest). The post creates nothing – a draft waits until the person saves
 * it on the page behind it.
 */

/** A real 2 × 2 PNG – without GD. */
function sharedPng(): string
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 2, 2, 8, 2, 0, 0, 0))
        .$chunk('IDAT', (string) gzcompress(str_repeat("\0".str_repeat("\xff\x00\x00", 2), 2))).$chunk('IEND', '');
}

it('offers itself in the share menu of the installed app', function (): void {
    $this->get(route('manifest', 'blue'))->assertOk()
        ->assertJsonPath('share_target.action', route('share.receive'))
        ->assertJsonPath('share_target.method', 'POST')
        ->assertJsonPath('share_target.params.files.0.name', 'files');
});

it('keeps what was shared as a draft and creates the note only when saved', function (): void {
    $folder = Folder::factory()->create(['name' => 'Lesen']);
    $this->actingAs(User::factory()->writer()->create(['preferences' => ['defaultFolder' => $folder->id]]));

    $this->post(route('share.receive'), [
        'title' => 'Ein guter Artikel',
        'text' => 'Unbedingt lesen.',
        'url' => 'https://example.org/artikel',
        'files' => [
            UploadedFile::fake()->createWithContent('foto.png', sharedPng()),
            UploadedFile::fake()->createWithContent('plan.pdf', '%PDF-1.4 klein'),
        ],
    ])->assertRedirect(route('share'));
    expect(Note::count())->toBe(0);

    $page = Livewire::test(ShareTarget::class)
        ->assertSet('title', 'Ein guter Artikel')
        ->assertSet('folder', $folder->id)
        ->assertSee('foto.png')->assertSee('plan.pdf');
    $image = StoredFile::where('name', 'foto.png')->sole();
    $pdf = StoredFile::where('name', 'plan.pdf')->sole();
    expect($image->isImage())->toBeTrue()->and($image->width)->toBe(2);

    $page->set('text', 'Unbedingt lesen – vor allem Teil 2.')->call('save');
    $note = Note::sole();
    expect($note->title)->toBe('Ein guter Artikel')
        ->and($note->folder_id)->toBe($folder->id)
        ->and($note->markdown)->toBe("Unbedingt lesen – vor allem Teil 2.\n\n<https://example.org/artikel>\n\n![foto.png](bild:{$image->id})\n\n[plan.pdf](datei:{$pdf->id})");
    $page->assertRedirect(route('home', ['notiz' => $note->id]));

    // The draft is gone – the page has nothing left to save.
    Livewire::test(ShareTarget::class)->assertSee('Gerade liegt nichts bereit');
});

it('turns a shared link alone into a titled link note', function (): void {
    $this->actingAs(User::factory()->writer()->create());

    $this->post(route('share.receive'), ['text' => 'https://www.example.org/rezept']);
    Livewire::test(ShareTarget::class)->assertSet('title', 'example.org')->call('save');

    expect(Note::sole()->markdown)->toBe('<https://www.example.org/rezept>');
});

it('throws the draft and its files away on request', function (): void {
    $this->actingAs(User::factory()->writer()->create());
    $this->post(route('share.receive'), ['files' => [UploadedFile::fake()->createWithContent('foto.png', sharedPng())]]);
    expect(StoredFile::count())->toBe(1);

    Livewire::test(ShareTarget::class)->call('discard')->assertRedirect(route('home'));

    expect(StoredFile::count())->toBe(0)->and(Note::count())->toBe(0);
});

it('skips files that are too large and says so', function (): void {
    $this->actingAs(User::factory()->writer()->create());

    $this->post(route('share.receive'), ['files' => [UploadedFile::fake()->create('riesig.mov', 21 * 1024)]]);

    Livewire::test(ShareTarget::class)->assertSee('1 Datei war zu groß oder zu viele');
    expect(StoredFile::count())->toBe(0);
});

it('is for writing roles only', function (): void {
    $this->actingAs(User::factory()->reader()->create());

    $this->post(route('share.receive'), ['text' => 'Hallo'])->assertForbidden();
    $this->get(route('share'))->assertForbidden();
});

it('keeps the text through the sign-in when the session ran out – files are left out', function (): void {
    $writer = User::factory()->writer()->create(['password' => 'geheim-geheim']);

    $this->post(route('share.receive'), [
        'text' => 'Nicht verlieren',
        'files' => [UploadedFile::fake()->createWithContent('foto.png', sharedPng())],
    ])->assertRedirect(route('login'));
    expect(StoredFile::count())->toBe(0);

    $this->actingAs($writer);
    $this->get(session('url.intended'))->assertOk();
    Livewire::test(ShareTarget::class)->assertSet('text', 'Nicht verlieren')
        ->assertSee('Du warst abgemeldet – 1 Datei kam deshalb nicht mit.');
});
