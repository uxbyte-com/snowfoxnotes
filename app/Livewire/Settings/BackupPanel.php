<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\FileKind;
use App\Enums\Role;
use App\Exceptions\ImportRejected;
use App\Livewire\Authorization\Allow;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Livewire\Events;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Backup\LegacyImport;
use App\Services\Import\Importer;
use App\Services\Import\ImportJob;
use App\Services\Notes\MarkdownImport;
use App\Settings\InstanceSettings;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Settings → Sichern und Einlesen: the ZIP backup, reading backups back in
 * (admins), and for everyone who writes: Markdown files and the exports of
 * Obsidian, Notion and Evernote.
 */
#[RequiresRole(Role::Admin)]
final class BackupPanel extends Component
{
    use ReportsOutcome;
    use WithFileUploads;

    /** Kilobytes – backups of the old app with all their files can be large. */
    private const MAX_BACKUP_KILOBYTES = 1024 * 1024;

    /** An uploaded backup – read as soon as it has arrived. */
    public ?TemporaryUploadedFile $backup = null;

    /** Reads a backup – the JSON from "Exportieren" or a ZIP of this or the old server. */
    public function updatedBackup(LegacyImport $import): void
    {
        $this->validate(['backup' => ['file', 'max:'.self::MAX_BACKUP_KILOBYTES]]);
        $this->clearOutcome();
        try {
            $this->succeed($import->fromPath((string) $this->backup?->getRealPath())->sentence());
        } catch (Throwable $error) {
            // Foreign files fail in many ways – every one of them is worth a sentence, not an error page.
            $this->fail($error->getMessage() ?: __('Das Einlesen ist fehlgeschlagen.'));
        } finally {
            $this->backup = null;
        }
    }

    /**
     * Markdown files the browser has read – each becomes a note.
     *
     * @param  array<mixed>  $files
     */
    #[Allow(Role::User)]
    public function importMarkdown(MarkdownImport $import, array $files): void
    {
        $this->succeed(Format::count($import->import($files), 'Notiz eingelesen.', 'Notizen eingelesen.'));
    }

    /** The import from another app this panel is showing (App\Services\Import\Importer) – set by the server only. */
    #[Locked]
    #[Allow(Role::User)]
    public ?string $importId = null;

    /** An import left half done – after a reload it waits here to go on. */
    public function mount(Importer $importer): void
    {
        $this->importId = Auth::user()?->canWrite() ? $importer->pending($this->user())?->id : null;
    }

    /** An export of Obsidian, Notion or Evernote has arrived – what is in it? */
    #[Allow(Role::User)]
    public function prepareImport(Importer $importer, string $fileId): void
    {
        $this->clearOutcome();
        $package = StoredFile::query()->ofKind(FileKind::Import)->find($fileId);
        try {
            $this->importId = $importer->prepare($package ?? throw new ImportRejected(__('Das Paket kam nicht vollständig an.')), $this->user())->id;
        } catch (ImportRejected $rejected) {
            $this->fail($rejected->getMessage());
        }
    }

    /**
     * One step of the import – the browser calls again until it is done.
     *
     * @return bool whether it is done
     */
    #[Allow(Role::User)]
    public function runImport(Importer $importer): bool
    {
        if ($this->importId === null) {
            return true;
        }
        try {
            $job = $importer->step($this->importId, $this->user());
        } catch (ImportRejected $rejected) {
            $this->importId = null;
            $this->fail($rejected->getMessage());

            return true;
        }
        if (! $job->finished()) {
            return false;
        }
        $this->importId = null;
        $this->succeed(self::summary($job));
        $this->dispatch(Events::TREE_CHANGED);

        return true;
    }

    #[Allow(Role::User)]
    public function cancelImport(Importer $importer): void
    {
        if ($this->importId !== null) {
            $importer->cancel($this->importId, $this->user());
            $this->importId = null;
            $this->dispatch(Events::TREE_CHANGED);
        }
    }

    public function render(InstanceSettings $settings, Importer $importer): View
    {
        return view('livewire.settings.backup', [
            'lastFullBackup' => $settings->lastFullBackup(),
            'import' => $this->importId !== null ? $importer->find($this->importId, $this->user()) : null,
        ]);
    }

    private static function summary(ImportJob $job): string
    {
        $values = [
            'notes' => Format::count($job->imported, 'Notiz', 'Notizen'),
            'source' => $job->source->label(),
            'files' => Format::count($job->filesStored, 'Datei', 'Dateien'),
            'folder' => Folder::find($job->rootFolderId)->name ?? '',
        ];
        $text = $job->filesStored > 0
            ? __(':notes aus :source eingelesen, dazu :files. Sie liegen im Ordner „:folder“ – nur für dich, bis du ihn im Ordnermenü freigibst.', $values)
            : __(':notes aus :source eingelesen. Sie liegen im Ordner „:folder“ – nur für dich, bis du ihn im Ordnermenü freigibst.', $values);
        if ($job->problems !== []) {
            $text .= ' '.__('Nicht übernommen: :problems', ['problems' => implode(' · ', $job->problems)]);
        }

        return $text;
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
