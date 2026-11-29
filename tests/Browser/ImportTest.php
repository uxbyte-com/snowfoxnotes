<?php

declare(strict_types=1);

use App\Models\Folder;
use App\Models\Note;
use Illuminate\Support\Facades\File;

/*
 * An Obsidian vault from the settings to the notes: the upload in chunks, the
 * preview, the steps – in the real browser.
 */

beforeEach(function (): void {
    config(['notes.import.directory' => sys_get_temp_dir().'/snowfox-import-'.bin2hex(random_bytes(4)), 'notes.import.step_seconds' => 0]);
    signIn();
});

afterEach(function (): void {
    File::deleteDirectory((string) config('notes.import.directory'));
});

it('imports an exported vault step by step', function (): void {
    $zip = sys_get_temp_dir().'/vault-'.bin2hex(random_bytes(4)).'.zip';
    $archive = new ZipArchive;
    $archive->open($zip, ZipArchive::CREATE);
    $archive->addFromString('Vault/Rom.md', 'Siehe [[Paris]].');
    $archive->addFromString('Vault/Paris.md', 'Louvre');
    $archive->addFromString('Vault/Lyon.md', 'Bouchon');
    $archive->close();

    $page = withoutTour(visit('/einstellungen?bereich=backup'));
    // As the file picker hands it over – the browser here may not read local paths.
    $page->script('(() => {
        const bytes = Uint8Array.from(atob('.json_encode(base64_encode((string) file_get_contents($zip))).'), (c) => c.charCodeAt(0))
        const files = new DataTransfer()
        files.items.add(new File([bytes], "vault.zip", { type: "application/zip" }))
        const input = document.querySelector(\'input[accept=".zip,.enex,application/zip"]\')
        input.files = files.files
        input.dispatchEvent(new Event("change", { bubbles: true }))
    })()');
    $page->assertSee('Gefunden in Obsidian: 3 Notizen in 0 Ordner.')
        ->click('Jetzt einlesen')
        ->assertSee('3 Notizen aus Obsidian eingelesen.')
        ->assertNoJavaScriptErrors();

    expect(Folder::where('name', 'Import aus Obsidian')->exists())->toBeTrue()
        ->and(Note::where('title', 'Rom')->value('markdown'))->toContain('|Paris]]');
    unlink($zip);
});
