{{-- Lives only in the browser – no server state, hence no component. Every choice applies at once, the preview shows it. --}}
<section class="reading-preview" aria-label="{{ __('Vorschau') }}">
    <div class="reading-preview__head">
        <span class="field__label">{{ __('Vorschau') }}</span>
        <span class="reading-preview__measure" x-text="previewMeasure()"></span>
    </div>
    <div class="reading-preview__column">
        <p class="editor__title reading-preview__title">{{ __('Ideen fürs Wochenende') }}</p>
        <div class="ProseMirror reading-preview__text">
            <p>{!! __('Samstag früh zum Flohmarkt am Main, danach mit dem Rad an den See – Badesachen nicht vergessen. Abends <a>Tomatensuppe</a> nach dem Rezept von Oma.') !!}</p>
            <ul>
                <li><p>{{ __('Fahrräder aufpumpen') }}</p></li>
                <li><p>{{ __('Picknickdecke und Thermoskanne einpacken') }}</p></li>
            </ul>
        </div>
    </div>
</section>

<div class="settings__inner">
    <x-settings.section :title="__('Schrift')">
        <x-settings.row :label="__('Schriftart')" :hint="__('Gilt für die ganze App. Alle Schriften liefert dein Server selbst aus – nichts wird von außen geladen.')" stacked>
            <div class="typeface-picker" role="radiogroup" aria-label="{{ __('Schriftart') }}">
                <template x-for="typeface in typefaces" :key="typeface.id">
                    <button type="button" role="radio" class="typeface-option"
                            x-bind:class="{ 'typeface-option--on': $store.prefs.typeface === typeface.id }"
                            x-bind:aria-checked="String($store.prefs.typeface === typeface.id)"
                            x-bind:data-typeface-sample="typeface.id"
                            x-on:click="$store.prefs.set('typeface', typeface.id)">
                        <span class="typeface-option__sample" aria-hidden="true">Aa</span>
                        <span class="typeface-option__text">
                            <span class="typeface-option__label" x-text="typeface.label"></span>
                            <span class="typeface-option__hint" x-text="typeface.hint"></span>
                        </span>
                    </button>
                </template>
            </div>
        </x-settings.row>

        <x-settings.row :label="__('Schriftgröße')" :hint="__('Für den Text der Notizen, nicht für die Bedienung. Gilt nur auf diesem Gerät – auf dem Handy darf sie anders sein als am Laptop.')">
            @include('livewire.settings.partials.pref-choice', ['key' => 'fontSize', 'options' => 'fontSizes', 'label' => __('Schriftgröße')])
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Zeilen')">
        <x-settings.row :label="__('Zeilenabstand')" :hint="__('Mehr Luft zwischen den Zeilen erleichtert das Lesen, etwa bei Legasthenie.')">
            @include('livewire.settings.partials.pref-choice', ['key' => 'leading', 'options' => 'leadings', 'label' => __('Zeilenabstand')])
        </x-settings.row>

        <x-settings.row :label="__('Zeilenbreite')" :hint="__('Wie breit der Text höchstens läuft. Am Handy gilt immer die volle Breite.')">
            @include('livewire.settings.partials.pref-choice', ['key' => 'lineWidth', 'options' => 'lineWidths', 'label' => __('Zeilenbreite')])
        </x-settings.row>
    </x-settings.section>
</div>
