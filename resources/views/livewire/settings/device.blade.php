{{-- Lives only in the browser – no server state, hence no component. --}}
<div class="settings__inner">
    <x-settings.section :title="__('Offline verfügbar')"
                        :description="__('Was dieses Gerät zusätzlich bereithält, damit du auch ohne Verbindung lesen und schreiben kannst.')">
        <x-settings.row :label="__('Auf diesem Gerät')">
            <x-slot:details>
                <span class="settings-row__hint" x-text="offlineSummary()"></span>
            </x-slot:details>
            <div class="segmented" role="radiogroup" aria-label="{{ __('Offline verfügbar') }}">
                <button type="button" role="radio" class="segmented__option"
                        x-bind:class="{ 'segmented__option--on': !$store.offline.everything }"
                        x-bind:aria-checked="String(!$store.offline.everything)"
                        x-bind:disabled="$store.offline.state.busy"
                        x-on:click="$store.offline.setEverything(false)">{{ __('Nur Markiertes') }}</button>
                <button type="button" role="radio" class="segmented__option"
                        x-bind:class="{ 'segmented__option--on': $store.offline.everything }"
                        x-bind:aria-checked="String($store.offline.everything)"
                        x-bind:disabled="$store.offline.state.busy"
                        x-on:click="$store.offline.everything || $store.offline.askEverything()">{{ __('Alles') }}</button>
            </div>
        </x-settings.row>

        <x-settings.row :label="__('Was bereitliegt')" :hint="__('Einzelne Notizen und Ordner wieder freigeben, Platz auf dem Gerät prüfen.')">
            <button type="button" class="button" x-on:click="$store.offline.openManager()">{{ __('Verwalten …') }}</button>
        </x-settings.row>
        <x-slot:footer>{{ __('„Alles“ legt auch sämtliche Bilder und PDFs auf diesem Gerät ab.') }}</x-slot:footer>
    </x-settings.section>

    <x-settings.section :title="__('Einstieg')">
        <x-settings.row :label="__('Rundgang')" :hint="__('Zeigt die wichtigsten Stellen der App noch einmal.')">
            <button type="button" class="button" x-on:click="$store.prefs.set('tourDone', false); window.location.assign(@js(route('home')))">{{ __('Erneut zeigen') }}</button>
        </x-settings.row>

        <x-settings.row :label="__('Was ist neu')" :hint="__('Die Neuerungen der letzten Version noch einmal.')">
            <button type="button" class="button" x-on:click="openWhatsNew()">{{ __('Anzeigen') }}</button>
        </x-settings.row>

        <x-settings.row :label="__('Tastenkürzel')" :hint="__('Alle Kürzel auf einen Blick – auch jederzeit über ⌘/.')">
            <button type="button" class="button" x-on:click="openShortcuts()">{{ __('Anzeigen') }}</button>
        </x-settings.row>
    </x-settings.section>
</div>
