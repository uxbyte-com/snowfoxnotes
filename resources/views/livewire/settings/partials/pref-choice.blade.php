{{--
    A segmented choice for one device preference ($store.prefs).
    $key: the preference, $options: the option list on settingsPage (resources/js/components/settings.ts), $label: for screen readers.
--}}
<div class="segmented" role="radiogroup" aria-label="{{ $label }}">
    <template x-for="option in {{ $options }}" :key="option.id">
        <button type="button" role="radio" class="segmented__option"
                x-bind:class="{ 'segmented__option--on': $store.prefs.{{ $key }} === option.id }"
                x-bind:aria-checked="String($store.prefs.{{ $key }} === option.id)"
                x-on:click="$store.prefs.set('{{ $key }}', option.id)" x-text="option.label"></button>
    </template>
</div>
