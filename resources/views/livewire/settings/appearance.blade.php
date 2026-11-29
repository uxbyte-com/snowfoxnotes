{{-- Lives only in the browser – no server state, hence no component. Every choice applies at once. --}}
<div class="settings__inner">
    <x-settings.section :title="__('Erscheinungsbild')">
        <x-settings.row :label="__('Modus')">
            <x-slot:details>
                <span class="settings-row__hint" x-text="$store.prefs.theme === 'system' ? @js(__('Folgt der Einstellung deines Geräts.')) : @js(__('Bleibt so, egal was dein Gerät einstellt.'))"></span>
            </x-slot:details>
            @include('livewire.settings.partials.pref-choice', ['key' => 'theme', 'options' => 'themes', 'label' => __('Modus')])
        </x-settings.row>

        <x-settings.row :label="__('Akzentfarbe')" :hint="__('Färbt Buttons, Auswahl, Links und das App-Symbol.')">
            <div class="accent-picker" role="radiogroup" aria-label="{{ __('Akzentfarbe') }}">
                <template x-for="accent in accents" :key="accent.id">
                    <button type="button" role="radio" class="accent-swatch"
                            x-bind:class="{ 'accent-swatch--on': $store.prefs.accent === accent.id }"
                            x-bind:aria-checked="String($store.prefs.accent === accent.id)"
                            x-bind:aria-label="accent.label" x-bind:title="accent.label"
                            x-bind:style="`background: ${accent.swatch}`"
                            x-on:click="$store.prefs.set('accent', accent.id)"></button>
                </template>
            </div>
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Auf dem Home-Bildschirm')"
                        :description="__('Wenn du die App auf dem Handy oder Tablet ablegst.')">
        <x-settings.row :label="__('Name unter dem Symbol')" :hint="__('Nur auf iPhone und iPad und nur auf diesem Gerät; Android nimmt den Namen der Instanz.')">
            <input class="field__input settings-row__input" maxlength="20" x-bind:placeholder="defaultAppName()" aria-label="{{ __('Name unter dem Symbol') }}"
                   x-bind:value="$store.prefs.appName"
                   x-on:change="$store.prefs.set('appName', $event.target.value.trim() || defaultAppName())">
        </x-settings.row>
        <x-slot:footer>{{ __('Name und Farbe gelten, sobald du die App neu zum Home-Bildschirm hinzufügst. Ein schon abgelegtes Symbol ändert sich nicht.') }}</x-slot:footer>
    </x-settings.section>
</div>
