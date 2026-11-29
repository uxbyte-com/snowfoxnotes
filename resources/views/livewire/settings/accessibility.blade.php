{{-- Lives only in the browser – no server state, hence no component. "Automatisch" follows the device's accessibility settings. --}}
<div class="settings__inner">
    <x-settings.section :title="__('Sehen')">
        <x-settings.row :label="__('Kontrast')" :hint="__('„Erhöht“ macht Nebentexte dunkler und Linien kräftiger. „Automatisch“ folgt „Kontrast erhöhen“ auf deinem Gerät.')">
            @include('livewire.settings.partials.pref-choice', ['key' => 'contrast', 'options' => 'contrasts', 'label' => __('Kontrast')])
        </x-settings.row>

        <x-settings.row as="label" :label="__('Links unterstreichen')" :hint="__('Links in Notizen und im Handbuch erkennt man dann nicht nur an der Farbe.')">
            <input type="checkbox" class="switch" x-bind:checked="$store.prefs.underlineLinks" x-on:change="$store.prefs.set('underlineLinks', $event.target.checked)">
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Bewegung')">
        <x-settings.row :label="__('Animationen')" :hint="__('„Reduziert“ schaltet Animationen und weiche Übergänge ab. „Automatisch“ folgt „Bewegung reduzieren“ auf deinem Gerät.')">
            @include('livewire.settings.partials.pref-choice', ['key' => 'motion', 'options' => 'motions', 'label' => __('Animationen')])
        </x-settings.row>
    </x-settings.section>
</div>
