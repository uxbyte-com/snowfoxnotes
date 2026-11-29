<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Enums\TrashPeriod;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Models\Folder;
use App\Models\Label;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Services\Files\Uploads;
use App\Services\Notes\Housekeeping;
use App\Services\Notes\Versions;
use App\Services\Search\Search;
use App\Settings\InstanceSettings;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Daten: what is stored, and the rules that apply to everyone –
 * trash period, version history, cleaning up. Everyone sees it, only admins
 * change it.
 */
#[RequiresRole(Role::Admin)]
final class DataPanel extends Component
{
    use ReportsOutcome;

    public function setTrashDays(InstanceSettings $settings, Housekeeping $housekeeping, int $days): void
    {
        $period = TrashPeriod::tryFrom($days);
        if ($period !== null) {
            // The new period applies at once, not only in an hour.
            $settings->setTrashPeriod($period);
            $housekeeping->maybePurgeTrash();
        }
    }

    public function clearAllVersions(Versions $versions): void
    {
        $versions->clearAll();
        $this->succeed(__('Alle Verläufe wurden gelöscht. Die Notizen selbst sind unverändert.'));
    }

    public function maintenance(Housekeeping $housekeeping, Search $search): void
    {
        $purged = $housekeeping->purgeOldTrash();
        $files = $housekeeping->pruneFiles();
        $search->rebuild();
        $this->succeed(__('Aufgeräumt: :entries aus dem Papierkorb, :files ohne Notiz. Suchindex neu aufgebaut.', [
            'entries' => Format::count($purged, 'Eintrag', 'Einträge'),
            // Not Format::count with „Datei“: that word alone is a heading elsewhere („File“ in English).
            'files' => $files === 1 ? __(':count Datei', ['count' => Format::number($files)]) : __(':count Dateien', ['count' => Format::number($files)]),
        ]));
    }

    public function render(InstanceSettings $settings, Uploads $uploads, Versions $versions): View
    {
        $versionCount = NoteVersion::query()->count();

        return view('livewire.settings.data', [
            'trashPeriod' => $settings->trashPeriod(),
            'counts' => [
                'folders' => Folder::query()->count(),
                'notes' => Note::query()->count(),
                'labels' => Label::query()->count(),
            ],
            'versions' => $versionCount,
            'versionBytes' => $versionCount > 0 ? $versions->storedBytes() : 0,
            'storage' => $uploads->usage(),
        ]);
    }
}
