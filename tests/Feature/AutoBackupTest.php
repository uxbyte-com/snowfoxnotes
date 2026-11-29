<?php

declare(strict_types=1);

use App\Enums\BackupInterval;
use App\Enums\SettingKey;
use App\Livewire\Settings\AutoBackupPanel;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Backup\AutoBackup;
use App\Services\Notes\Folders;
use App\Services\Notes\Notes;
use App\Settings\InstanceSettings;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * The instance backs itself up: in steps after ordinary requests, kept on the
 * server as many times as the admin chose, and copied to a WebDAV folder.
 */

beforeEach(function (): void {
    $this->signIn(User::factory()->admin()->create());
    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'snowfox-backups-'.bin2hex(random_bytes(4));
    config(['notes.backup.directory' => $this->directory]);
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/** A file with bytes on the (faked) disk. */
function backupFile(string $name, string $content): StoredFile
{
    $file = StoredFile::factory()->create(['name' => $name, 'size' => strlen($content), 'received' => strlen($content)]);
    StoredFile::disk()->put($file->path(), $content);

    return $file;
}

it('is due only when switched on – once a day, and not on every visit after a failure', function (): void {
    $backup = app(AutoBackup::class);
    $settings = app(InstanceSettings::class);
    expect($backup->due())->toBeFalse();

    $settings->setAutoBackup(BackupInterval::Daily, 7);
    expect($backup->due())->toBeTrue();

    $settings->put(SettingKey::AutoBackupDoneAt, (string) now()->subHours(5)->getTimestamp());
    expect($backup->due())->toBeFalse();
    $this->travel(19)->hours();
    expect($backup->due())->toBeTrue();

    $settings->put(SettingKey::AutoBackupProblem, json_encode(['at' => now()->getTimestamp(), 'text' => 'Platte voll']));
    expect($backup->due())->toBeFalse();
});

it('writes the whole instance in steps – a step cut off midway leaves no hole', function (): void {
    $private = app(Folders::class)->create(null, 'Tagebuch');
    $first = backupFile('liste.txt', 'Milch, Brot');
    $second = backupFile('plan.txt', 'Erst Kaffee');
    app(Notes::class)->create($private->id, 'Geheim', 'Siehe [liste.txt](datei:'.$first->id.')');
    $backup = app(AutoBackup::class);

    // One file per step: the first step writes the start and one file …
    expect($backup->work(0))->toBeFalse()
        ->and($backup->progress())->toBe(['done' => 1, 'total' => 2])
        ->and($backup->archives())->toBe([]);
    // … and a step that was cut off after writing leaves bytes behind the saved state.
    file_put_contents($this->directory.'/.laufend.zip', 'abgebrochen', FILE_APPEND);

    expect($backup->work(0))->toBeTrue()
        ->and($backup->running())->toBeFalse();
    $archive = $backup->archives()[0];
    $zip = new ZipArchive;
    expect($zip->open($this->directory.'/'.$archive['name'], ZipArchive::CHECKCONS))->toBeTrue()
        ->and($zip->getFromName('dateien/'.$first->id.'__liste.txt'))->toBe('Milch, Brot')
        ->and($zip->getFromName('dateien/'.$second->id.'__plan.txt'))->toBe('Erst Kaffee')
        ->and($zip->getFromName('notizen.json'))->toContain('Geheim');
    $zip->close();
    expect($backup->doneAt())->toBeGreaterThan(0)->and($backup->problem())->toBeNull();
});

it('keeps as many as the admin chose – the newest', function (): void {
    app(InstanceSettings::class)->setAutoBackup(BackupInterval::Daily, 3);
    $backup = app(AutoBackup::class);
    foreach (range(1, 5) as $day) {
        $this->travelTo(now()->setDate(2026, 11, $day)->setTime(3, 0));
        $backup->work(null);
    }

    expect(array_column($backup->archives(), 'name'))->toBe([
        'snowfox-notes-instanz-2026-11-05-030000.zip',
        'snowfox-notes-instanz-2026-11-04-030000.zip',
        'snowfox-notes-instanz-2026-11-03-030000.zip',
    ]);
});

it('copies each new backup to the WebDAV folder and drops the old copies there too', function (): void {
    Http::fake(['cloud.example.org/*' => Http::response('', 201)]);
    $settings = app(InstanceSettings::class);
    $settings->setAutoBackup(BackupInterval::Daily, 1);
    $settings->setOffsite('https://cloud.example.org/dav/Sicherungen/', 'dennis', 'app-passwort');
    $backup = app(AutoBackup::class);

    $this->travelTo(now()->setDate(2026, 11, 3)->setTime(3, 0));
    $backup->work(null);
    $this->travelTo(now()->setDate(2026, 11, 4)->setTime(3, 0));
    $backup->work(null);

    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'PUT'
        && $request->url() === 'https://cloud.example.org/dav/Sicherungen/snowfox-notes-instanz-2026-11-04-030000.zip'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('dennis:app-passwort')));
    Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'DELETE'
        && str_ends_with($request->url(), 'snowfox-notes-instanz-2026-11-03-030000.zip'));
    expect($backup->offsiteDoneAt())->toBeGreaterThan(0);
});

it('keeps the backup when the copy fails – and says why', function (): void {
    Http::fake(['cloud.example.org/*' => Http::response('', 507)]);
    app(InstanceSettings::class)->setOffsite('https://cloud.example.org/dav', 'dennis', 'geheim');
    $backup = app(AutoBackup::class);

    expect($backup->work(null))->toBeTrue()
        ->and($backup->archives())->toHaveCount(1)
        ->and($backup->offsiteProblem()['text'] ?? '')->toBe('Dort ist kein Platz mehr.');
});

it('notes a failed backup instead of throwing it at a visitor, and starts afresh next time', function (): void {
    // A file where the directory should be – no system can create a folder beneath it.
    $blocker = tempnam(sys_get_temp_dir(), 'blocker');
    config(['notes.backup.directory' => $blocker.DIRECTORY_SEPARATOR.'sicherungen']);
    $backup = app(AutoBackup::class);

    expect($backup->work(null))->toBeFalse()
        ->and($backup->problem()['text'] ?? '')->toBe('Der Ordner für Sicherungen ließ sich nicht anlegen.')
        ->and($backup->running())->toBeFalse();
});

it('saves the WebDAV folder only once it answers', function (): void {
    Http::fake([
        'falsch.example.org/*' => Http::response('', 401),
        'cloud.example.org/*' => Http::response('', 207),
    ]);

    Livewire::test(AutoBackupPanel::class)
        ->set('offsiteUrl', 'http://cloud.example.org/dav')->call('saveOffsite')
        ->assertSee('Die Adresse muss mit https:// beginnen.')
        ->set('offsiteUrl', 'https://falsch.example.org/dav')->set('offsiteUser', 'dennis')->set('offsitePassword', 'x')->call('saveOffsite')
        ->assertSee('Name oder Passwort stimmen nicht');
    expect(app(InstanceSettings::class)->offsite())->toBeNull();

    Livewire::test(AutoBackupPanel::class)
        ->set('offsiteUrl', 'https://cloud.example.org/dav/')->set('offsiteUser', 'dennis')->set('offsitePassword', 'geheim')->call('saveOffsite')
        ->assertSee('Gespeichert')->assertSet('offsitePassword', '');
    expect(app(InstanceSettings::class)->offsite())->toBe(['url' => 'https://cloud.example.org/dav', 'user' => 'dennis', 'password' => 'geheim']);
    // The stored password is never handed back to the page.
    Livewire::test(AutoBackupPanel::class)->assertDontSee('geheim');
});

it('sets interval and retention, backs up on demand and lets admins only download', function (): void {
    Livewire::test(AutoBackupPanel::class)
        ->call('setInterval', 'weekly')->call('setKeep', 14)->call('setKeep', 999)
        ->call('backupNow')->assertSee('Wird gesichert');
    $settings = app(InstanceSettings::class);
    expect($settings->backupInterval())->toBe(BackupInterval::Weekly)
        ->and($settings->backupsToKeep())->toBe(InstanceSettings::DEFAULT_BACKUPS_KEPT);

    $backup = app(AutoBackup::class);
    $backup->work(null);
    $name = $backup->archives()[0]['name'];
    $this->get(route('backup.archive', $name))->assertOk()->assertDownload($name);
    $this->get(route('backup.archive', '..%2F.env'))->assertNotFound();

    $this->actingAs(User::factory()->writer()->create());
    $this->get(route('backup.archive', $name))->assertForbidden();
});

it('backs up from the command line in one go – or only when due', function (): void {
    $this->artisan('notes:backup', ['--if-due' => true])->expectsOutput('Keine Sicherung fällig.')->assertSuccessful();
    $this->artisan('notes:backup')->assertSuccessful();

    expect(app(AutoBackup::class)->archives())->toHaveCount(1);
});
