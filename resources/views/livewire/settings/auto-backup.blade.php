{{--
    The automatic backup (App\Livewire\Settings\AutoBackupPanel). While one is under way the panel polls –
    each poll is a request, and after each request the backup moves on a step (App\Http\Middleware\CarryOnBackup).
--}}
@use('App\Support\Format')
@use('Illuminate\Support\Carbon')
<div @if ($progress !== null) wire:poll.2s @endif>
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Automatisch sichern')"
                        :description="__('Die ganze Instanz als ZIP auf diesem Server – wie „Vollständig herunterladen“, nur von selbst. Mit einer Kopie außer Haus übersteht sie auch einen kaputten Server.')">
        <x-settings.row :label="__('Wie oft')">
            <x-segmented :label="__('Wie oft automatisch sichern')">
                @foreach (\App\Enums\BackupInterval::cases() as $option)
                    <x-segmented.option :checked="$interval === $option" wire:click="setInterval('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>
        <x-settings.row :label="__('Behalten')" :hint="__('Die ältesten gehen, sobald es mehr werden – hier und außer Haus.')">
            <select class="field__input settings-row__input" aria-label="{{ __('Wie viele Sicherungen behalten') }}"
                    x-on:change="$wire.setKeep(Number($event.target.value))">
                @foreach (\App\Livewire\Settings\AutoBackupPanel::KEEP_CHOICES as $choice)
                    <option value="{{ $choice }}" @selected($keep === $choice)>{{ Format::count($choice, 'Sicherung', 'Sicherungen') }}</option>
                @endforeach
            </select>
        </x-settings.row>
        <x-settings.row :label="__('Stand')" stacked>
            <x-slot:details>
                @if ($progress !== null)
                    <span class="settings-row__hint settings-row__hint--ok">{{ __('Wird gesichert … :done von :total Dateien', ['done' => Format::number($progress['done']), 'total' => Format::number($progress['total'])]) }}</span>
                @elseif ($failure !== null)
                    <span class="settings-row__hint settings__problem">{{ __('Zuletzt fehlgeschlagen (:when): :problem', ['when' => Format::fullDate(Carbon::createFromTimestamp($failure['at'])), 'problem' => $failure['text']]) }}</span>
                @elseif ($doneAt > 0)
                    <span class="settings-row__hint">{{ __('Zuletzt gesichert: :when', ['when' => Format::fullDate(Carbon::createFromTimestamp($doneAt))]) }}</span>
                @else
                    <span class="settings-row__hint">{{ __('Noch keine automatische Sicherung.') }}</span>
                @endif
                @if ($offsite !== null && $progress === null)
                    @if ($offsiteFailure !== null)
                        <span class="settings-row__hint settings__problem">{{ __('Die Kopie außer Haus fehlt (:when): :problem', ['when' => Format::fullDate(Carbon::createFromTimestamp($offsiteFailure['at'])), 'problem' => $offsiteFailure['text']]) }}</span>
                    @elseif ($offsiteDoneAt > 0)
                        <span class="settings-row__hint">{{ __('Zuletzt außer Haus kopiert: :when', ['when' => Format::fullDate(Carbon::createFromTimestamp($offsiteDoneAt))]) }}</span>
                    @endif
                @endif
            </x-slot:details>
            <button type="button" class="button" wire:click="backupNow" @disabled($progress !== null)>{{ __('Jetzt sichern') }}</button>
        </x-settings.row>

        @foreach ($archives as $archive)
            <x-settings.row :label="Format::fullDate(Carbon::createFromTimestamp($archive['at']))" :hint="Format::bytes($archive['size'])" wire:key="archive-{{ $archive['name'] }}">
                <div class="settings-row__buttons">
                    <a class="button" href="{{ route('backup.archive', $archive['name']) }}" download><x-icon name="download" /> {{ __('Herunterladen') }}</a>
                    <button type="button" class="button button--danger-quiet" wire:click="delete('{{ $archive['name'] }}')"
                            wire:confirm="{{ __('Diese Sicherung vom Server löschen?') }}">{{ __('Löschen') }}</button>
                </div>
            </x-settings.row>
        @endforeach
        <x-slot:footer>{!! __('Läuft nebenbei, während hier gearbeitet wird – bei großen Beständen in mehreren Schritten. Mit Cron geht es auch ohne Besuch: :command', ['command' => '<code>php artisan notes:backup --if-due</code>']) !!}</x-slot:footer>
    </x-settings.section>

    <form wire:submit="saveOffsite">
        <x-settings.section :title="__('Kopie außer Haus')"
                            :description="__('Ein WebDAV-Ordner, etwa bei Nextcloud, einer Storage Box oder auf deinem NAS. Jede neue Sicherung geht auch dorthin.')">
            <x-settings.row :label="__('Ordner-Adresse')" :hint="__('Bei Nextcloud: Dateien → Einstellungen → WebDAV, dahinter der Ordner, etwa …/files/name/Sicherungen.')">
                <input class="field__input settings-row__input" type="url" wire:model="offsiteUrl" placeholder="https://cloud.example.org/remote.php/dav/files/name/Sicherungen" autocomplete="off" aria-label="{{ __('WebDAV-Adresse') }}">
            </x-settings.row>
            <x-settings.row :label="__('Benutzername')">
                <input class="field__input settings-row__input" wire:model="offsiteUser" autocomplete="off" aria-label="{{ __('Benutzername für WebDAV') }}">
            </x-settings.row>
            <x-settings.row :label="__('Passwort')" :hint="$offsite !== null ? __('Verschlüsselt hinterlegt. Leer lassen, um es zu behalten.') : __('Am besten ein App-Passwort nur für Snowfox.')">
                <input class="field__input settings-row__input" type="password" wire:model="offsitePassword" autocomplete="new-password"
                       placeholder="{{ $offsite !== null ? '••••••••' : '' }}" aria-label="{{ __('Passwort für WebDAV') }}">
            </x-settings.row>
            <x-settings.row :label="__('Übernehmen')">
                <div class="settings-row__buttons">
                    @if ($offsite !== null)
                        <button type="button" class="button button--danger-quiet" wire:click="removeOffsite">{{ __('Entfernen') }}</button>
                    @endif
                    <button type="submit" class="button button--primary" wire:loading.attr="disabled" wire:target="saveOffsite">{{ __('Prüfen und speichern') }}</button>
                </div>
            </x-settings.row>
        </x-settings.section>
    </form>
</div>
