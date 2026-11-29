<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\BackupInterval;
use App\Enums\Role;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Services\Backup\AutoBackup;
use App\Services\Backup\Offsite;
use App\Settings\InstanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Sichern und Einlesen → Automatisch sichern: how often the
 * instance backs itself up, how many backups stay, the ones on the server,
 * and the WebDAV folder a copy goes to (App\Services\Backup\AutoBackup).
 * Admins only – a backup holds the private folders of every account.
 */
#[RequiresRole(Role::Admin)]
final class AutoBackupPanel extends Component
{
    use ReportsOutcome;

    /** Choices for "Behalten" – a week, two, a month, two months of daily backups. */
    public const KEEP_CHOICES = [3, 7, 14, 30, 60];

    public string $offsiteUrl = '';

    public string $offsiteUser = '';

    public string $offsitePassword = '';

    public function mount(InstanceSettings $settings): void
    {
        $offsite = $settings->offsite();
        $this->offsiteUrl = $offsite['url'] ?? '';
        $this->offsiteUser = $offsite['user'] ?? '';
    }

    public function setInterval(InstanceSettings $settings, string $interval): void
    {
        $settings->setAutoBackup(BackupInterval::fromStored($interval), $settings->backupsToKeep());
    }

    public function setKeep(InstanceSettings $settings, int $keep): void
    {
        $settings->setAutoBackup($settings->backupInterval(), in_array($keep, self::KEEP_CHOICES, true) ? $keep : InstanceSettings::DEFAULT_BACKUPS_KEPT);
    }

    /** "Jetzt sichern" – the page then polls, and every poll carries the backup on a step. */
    public function backupNow(AutoBackup $backup): void
    {
        $this->clearOutcome();
        $backup->start();
    }

    public function delete(AutoBackup $backup, string $name): void
    {
        $backup->delete($name);
    }

    /** Saves the WebDAV folder – only once it answers, so no backup goes nowhere unnoticed. */
    public function saveOffsite(InstanceSettings $settings, Offsite $offsite): void
    {
        $this->clearOutcome();
        $stored = $settings->offsite();
        $password = $this->offsitePassword !== '' ? $this->offsitePassword : ($stored['password'] ?? '');
        $target = ['url' => rtrim(trim($this->offsiteUrl), '/'), 'user' => trim($this->offsiteUser), 'password' => $password];
        $problem = $offsite->check($target);
        if ($problem !== null) {
            $this->fail(__('Der Ordner ist nicht erreichbar: :problem', ['problem' => $problem]));

            return;
        }
        $settings->setOffsite($target['url'], $target['user'], $this->offsitePassword !== '' ? $this->offsitePassword : null);
        $this->offsitePassword = '';
        $this->succeed(__('Gespeichert – der Ordner antwortet. Jede neue Sicherung geht auch dorthin.'));
    }

    public function removeOffsite(InstanceSettings $settings): void
    {
        $settings->setOffsite('', '', null);
        $this->offsiteUrl = '';
        $this->offsiteUser = '';
        $this->offsitePassword = '';
        $this->succeed(__('Es geht keine Kopie mehr außer Haus. Die Sicherungen dort bleiben liegen.'));
    }

    public function render(InstanceSettings $settings, AutoBackup $backup): View
    {
        return view('livewire.settings.auto-backup', [
            'interval' => $settings->backupInterval(),
            'keep' => $settings->backupsToKeep(),
            'archives' => $backup->archives(),
            'progress' => $backup->progress(),
            'doneAt' => $backup->doneAt(),
            'failure' => $backup->problem(),
            'offsite' => $settings->offsite(),
            'offsiteDoneAt' => $backup->offsiteDoneAt(),
            'offsiteFailure' => $backup->offsiteProblem(),
        ]);
    }
}
