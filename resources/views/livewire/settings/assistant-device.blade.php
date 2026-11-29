{{-- The device half of Settings → AI-Assistant: lives only in the browser, so every account that may use the AI-Assistant sees it. --}}
<div class="settings__inner">
    <x-settings.section :title="__('Auf diesem Gerät')">
        <x-settings.row :label="__('AI-Assistant am Handy')" :hint="__('Der Wisch vom rechten Rand geht immer. „Als Knopf“ zeigt zusätzlich den Funken unten rechts – Tablets und Computer haben ihn ohnehin.')">
            <div class="segmented" role="radiogroup" aria-label="{{ __('AI-Assistant am Handy') }}">
                <button type="button" role="radio" class="segmented__option"
                        x-bind:class="{ 'segmented__option--on': $store.prefs.assistantAccess === 'swipe' }"
                        x-bind:aria-checked="String($store.prefs.assistantAccess === 'swipe')"
                        x-on:click="$store.prefs.set('assistantAccess', 'swipe')">{{ __('Per Wisch') }}</button>
                <button type="button" role="radio" class="segmented__option"
                        x-bind:class="{ 'segmented__option--on': $store.prefs.assistantAccess === 'button' }"
                        x-bind:aria-checked="String($store.prefs.assistantAccess === 'button')"
                        x-on:click="$store.prefs.set('assistantAccess', 'button')">{{ __('Als Knopf') }}</button>
            </div>
        </x-settings.row>
    </x-settings.section>
</div>
