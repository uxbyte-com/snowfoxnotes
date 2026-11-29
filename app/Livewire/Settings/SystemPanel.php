<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\FileKind;
use App\Enums\Role;
use App\Enums\UpdateOperation;
use App\Exceptions\UpdateCheckFailed;
use App\Exceptions\UpdateRejected;
use App\Livewire\Authorization\RequiresRole;
use App\Livewire\Concerns\ReportsOutcome;
use App\Livewire\Events;
use App\Models\StoredFile;
use App\Services\Clock;
use App\Services\Update\UpdateCheck;
use App\Services\Update\Updater;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Throwable;

/**
 * Settings → System: the running version, news of newer ones, installing
 * updates and going back – and the clock that drives reminders and backups
 * (App\Services\Clock). Admins only.
 */
#[RequiresRole(Role::Admin)]
final class SystemPanel extends Component
{
    use ReportsOutcome;

    /** The outcome of the last swap – shown once after the reload. */
    public function mount(Updater $updater): void
    {
        $result = $updater->takeResult();
        if ($result === null) {
            return;
        }
        $rollback = $result->operation === UpdateOperation::Rollback;
        if ($result->ok) {
            $version = ['version' => $updater->version()];
            $this->succeed($rollback ? __('Die vorige Fassung läuft wieder: :version.', $version) : __('Update eingespielt. Es läuft jetzt Fassung :version.', $version));
        } else {
            $error = ['error' => $result->error ?? __('unbekannter Fehler')];
            $this->fail($rollback
                ? __('Zurück fehlgeschlagen, die bisherige Fassung läuft weiter: :error', $error)
                : __('Update fehlgeschlagen, die bisherige Fassung läuft weiter: :error', $error));
        }
    }

    /** Checks and unpacks a package uploaded in chunks. */
    public function prepareUpdate(Updater $updater, string $fileId): void
    {
        $this->clearOutcome();
        $file = StoredFile::query()->ofKind(FileKind::Update)->find($fileId);
        if ($file === null || ! $file->complete) {
            $this->fail(__('Das Paket kam nicht vollständig an.'));

            return;
        }
        try {
            $info = $updater->prepare($file->absolutePath());
            $this->succeed(__('Paket geprüft: Fassung :version, :files Dateien, alle Prüfsummen in Ordnung.', ['version' => $info->version, 'files' => $info->files]));
        } catch (UpdateRejected $rejected) {
            $this->fail($rejected->getMessage());
        } catch (Throwable $error) {
            // Disk full, no permission … – said here instead of an error page.
            report($error);
            $this->fail($error->getMessage());
        } finally {
            // The package itself is no longer needed – and it carries an .env.
            $file->purge();
        }
    }

    public function applyUpdate(Updater $updater): void
    {
        $this->schedule($updater, fn () => $updater->scheduleApply());
    }

    public function rollbackUpdate(Updater $updater): void
    {
        $this->schedule($updater, fn () => $updater->scheduleRollback());
    }

    public function setUpdateCheck(UpdateCheck $check, bool $enabled): void
    {
        $check->setEnabled($enabled);
        $this->succeed($enabled
            ? __('Snowfox schaut jetzt einmal am Tag nach neuen Fassungen.')
            : __('Snowfox schaut nicht mehr nach neuen Fassungen.'));
    }

    public function checkForUpdate(UpdateCheck $check, Updater $updater): void
    {
        $this->clearOutcome();
        try {
            $latest = $check->check();
        } catch (UpdateCheckFailed $failed) {
            $this->fail($failed->getMessage());

            return;
        }
        $this->succeed(match (true) {
            $latest === null => __('Dort ist noch keine Fassung veröffentlicht.'),
            $check->available() !== null => __('Fassung :version ist erschienen.', ['version' => $latest->version]),
            $updater->isDevelopmentBuild() => __('Die neueste veröffentlichte Fassung ist :version. Diese Installation ist eine Entwicklungsfassung.', ['version' => $latest->version]),
            default => __('Alles auf dem neuesten Stand.'),
        });
    }

    public function discardUpdate(Updater $updater): void
    {
        $updater->discard();
        $this->succeed(__('Das vorbereitete Paket wurde verworfen.'));
    }

    /** A new tick address – the old one stops working, the cron service needs the new one. */
    public function renewTickToken(Clock $clock): void
    {
        $clock->renewToken();
        $this->succeed(__('Neue Takt-Adresse erzeugt. Trag sie beim Cron-Dienst ein – die alte gilt nicht mehr.'));
    }

    public function render(Updater $updater, UpdateCheck $check, Clock $clock): View
    {
        return view('livewire.settings.system', [
            'tickUrl' => route('tick', $clock->token()),
            'lastTick' => $clock->lastTick(),
            'updateFeedHost' => $check->feed() !== null ? (string) parse_url($check->feed(), PHP_URL_HOST) : null,
            'updateCheckEnabled' => $check->enabled(),
            'updateCheckedAt' => $check->checkedAt(),
            'newVersion' => $check->available(),
            'appVersion' => $updater->version(),
            'isDevelopmentBuild' => $updater->isDevelopmentBuild(),
            'updateProblem' => $updater->problem(),
            'preparedUpdate' => $updater->prepared(),
            'previousVersion' => $updater->previous(),
        ]);
    }

    /** @param  callable(): void  $schedule */
    private function schedule(Updater $updater, callable $schedule): void
    {
        try {
            $schedule();
            $this->dispatch(Events::UPDATE_RUNNING, from: $updater->version());
        } catch (UpdateRejected $rejected) {
            $this->fail($rejected->getMessage());
        } catch (Throwable $error) {
            report($error);
            $this->fail($error->getMessage());
        }
    }
}
