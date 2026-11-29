@use('App\Support\Format')
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Fassung')">
        <x-settings.row :label="__('Laufende Fassung')">
            <span class="settings-row__value">{{ $isDevelopmentBuild ? __('Entwicklung') : $appVersion }}</span>
        </x-settings.row>
        @if ($newVersion)
            <x-settings.row :label="__('Neue Fassung erschienen')"
                            :hint="__('Fassung :version: die ZIP-Datei dort laden und unten unter „Update einspielen“ wählen.', ['version' => $newVersion->version])">
                <a class="button button--primary" href="{{ $newVersion->url }}" target="_blank" rel="noopener noreferrer">{{ __('Zum Download') }}</a>
            </x-settings.row>
        @endif
        @if ($updateFeedHost)
            <x-settings.row as="label" :label="__('Nach neuen Fassungen schauen')"
                            :hint="__('Einmal am Tag, wenn ein Admin die App öffnet, fragt Snowfox bei :host nach der neuesten Fassung und sagt hier Bescheid. Geladen und eingespielt wird nichts von selbst.', ['host' => $updateFeedHost])">
                <input type="checkbox" class="switch" @checked($updateCheckEnabled) wire:change="setUpdateCheck($event.target.checked)">
            </x-settings.row>
            @if ($updateCheckEnabled)
                <x-settings.row :label="__('Zuletzt nachgesehen')"
                                :hint="$updateCheckedAt ? Format::localized(\Illuminate\Support\Carbon::createFromTimestamp($updateCheckedAt))->diffForHumans() : __('Noch nie.')">
                    <button type="button" class="button" wire:click="checkForUpdate" wire:loading.attr="disabled" wire:target="checkForUpdate">{{ __('Jetzt nachsehen') }}</button>
                </x-settings.row>
            @endif
        @endif
        <x-settings.row :label="__('Lizenz')" :hint="__('Freie Software: nutzen, ändern und weitergeben ist erlaubt. Wer eine veränderte Fassung anbietet, legt ihren Quellcode offen – dann NOTES_SOURCE_URL in der .env auf den eigenen Code setzen; das Handbuch verlinkt ihn für alle.')">
            <a class="button" href="{{ config('notes.source_url') }}" target="_blank" rel="noopener noreferrer">{{ __('GNU AGPL 3.0 · Quellcode') }}</a>
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Updates')"
                        :description="__('Datenbank, Dateien und die .env bleiben beim Einspielen unberührt.')">
        @if ($updateProblem)
            <x-settings.row :label="__('Update einspielen')">
                <x-slot:details>
                    <span class="settings-row__hint settings-row__hint--danger">{{ $updateProblem }}</span>
                </x-slot:details>
            </x-settings.row>
        @elseif ($preparedUpdate)
            <x-settings.row :label="__('Bereit zum Einspielen')"
                            :hint="__('Fassung :version · :files Dateien, Prüfsummen in Ordnung.', ['version' => $preparedUpdate->version, 'files' => $preparedUpdate->files])">
                <x-slot:details>
                    <span class="settings-row__hint settings-row__hint--ok" x-show="updateRunning" x-cloak>{{ __('Wird eingespielt – die Seite lädt gleich von selbst neu …') }}</span>
                </x-slot:details>
                <div class="settings-row__buttons" x-show="!updateRunning">
                    <button type="button" class="button" wire:click="discardUpdate">{{ __('Verwerfen') }}</button>
                    <button type="button" class="button button--primary" wire:click="applyUpdate"
                            wire:confirm="{{ __('Fassung :version jetzt einspielen? Die App ist dabei für ein paar Sekunden nicht erreichbar.', ['version' => $preparedUpdate->version]) }}">{{ __('Jetzt einspielen') }}</button>
                </div>
            </x-settings.row>
        @else
            <x-settings.row :label="__('Update einspielen')" :hint="__('Die ZIP-Datei eines Snowfox-Notes-Pakets.')">
                <x-slot:details>
                    <span class="settings-row__hint settings-row__hint--ok" x-show="updateProgress !== null" x-cloak
                          x-text="updateProgress < 1 ? @js(__('Wird hochgeladen … :percent %')).replace(':percent', Math.round(updateProgress * 100)) : @js(__('Wird geprüft und entpackt …'))"></span>
                </x-slot:details>
                <div x-show="!updateRunning && updateProgress === null">
                    <x-file-button accept=".zip,application/zip"
                                   x-on:change="uploadUpdate($wire, $event.target.files[0], (share) => updateProgress = share).finally(() => updateProgress = null); $event.target.value = ''">{{ __('Paket wählen …') }}</x-file-button>
                </div>
            </x-settings.row>
        @endif

        <x-settings.row :label="__('Zurück zur vorigen Fassung')"
                        :hint="$previousVersion && ! $preparedUpdate ? __('Notizen und Dateien bleiben dabei, wie sie sind.') : __('Keine vorige Fassung gespeichert.')">
            @if ($previousVersion && ! $preparedUpdate)
                <button type="button" class="button" x-show="!updateRunning" wire:click="rollbackUpdate"
                        wire:confirm="{{ __('Zurück zu Fassung :version? Notizen und Dateien bleiben, wie sie sind.', ['version' => $previousVersion->version]) }}">
                    {{ __('Zurück zu :version', ['version' => $previousVersion->version]) }}
                </button>
            @endif
        </x-settings.row>
    </x-settings.section>

    {{-- What has to happen at certain times (App\Services\Clock): the morning reminders, the automatic backup. --}}
    <x-settings.section :title="__('Zeitsteuerung')"
                        :description="__('Erinnerungen kommen pünktlich und Sicherungen laufen auch nachts, wenn den Server alle paar Minuten jemand weckt. Ohne das geschieht beides nur, während hier gearbeitet wird.')">
        <x-settings.row :label="__('Takt-Adresse')" stacked
                        :hint="__('Für Webspace ohne Cron: Lass einen Dienst wie cron-job.org diese Adresse alle fünf Minuten aufrufen. Sie ist geheim – wer sie kennt, kann nur den Takt geben, sonst nichts.')">
            <x-slot:details>
                <code class="settings-row__code" x-ref="tickUrl">{{ $tickUrl }}</code>
                <span class="settings-row__hint">
                    {{ $lastTick > 0 ? __('Zuletzt aufgerufen: :when', ['when' => Format::localized(\Illuminate\Support\Carbon::createFromTimestamp($lastTick))->diffForHumans()]) : __('Noch nie aufgerufen.') }}
                </span>
            </x-slot:details>
            <div class="settings-row__buttons">
                <button type="button" class="button" x-on:click="navigator.clipboard?.writeText($refs.tickUrl.textContent.trim())">{{ __('Kopieren') }}</button>
                <button type="button" class="button button--danger-quiet" wire:click="renewTickToken"
                        wire:confirm="{{ __('Eine neue Adresse erzeugen? Die alte funktioniert dann nicht mehr.') }}">{{ __('Neu erzeugen') }}</button>
            </div>
        </x-settings.row>
        <x-settings.row :label="__('Mit Cron')" stacked :hint="__('Wer Cron hat, nimmt stattdessen diesen Befehl, alle fünf Minuten:')">
            <x-slot:details>
                <code class="settings-row__code">*/5 * * * * cd {{ base_path() }} &amp;&amp; php artisan notes:tick</code>
            </x-slot:details>
        </x-settings.row>
    </x-settings.section>
</div>
