{{-- How the instance presents itself (App\Settings\Branding). Empty fields: Snowfox Notes as it ships. --}}
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Sprache')">
        <x-settings.row :label="__('Sprache der Instanz')" :hint="__('Für die Anmeldeseite und alle Konten, die unter Konto keine eigene gewählt haben.')">
            <x-segmented :label="__('Sprache der Instanz')">
                @foreach (\App\Enums\Language::cases() as $option)
                    <x-segmented.option :checked="$instanceLanguage === $option" wire:click="setLanguage('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Logo')"
                        :description="__('Erscheint auf der Anmeldeseite, oben in der Seitenleiste und als Symbol im Browser-Tab.')">
        <x-settings.row :label="__('Eigenes Logo')" :hint="__('PNG, JPEG oder WebP, quadratisch, am besten 512 × 512 Pixel, höchstens 1 MB.')">
            <x-slot:details>
                @error('logo') <span class="settings-row__hint settings-row__hint--danger">{{ $message }}</span> @enderror
                <span wire:loading wire:target="logo" class="settings-row__hint settings-row__hint--ok">{{ __('Wird hochgeladen …') }}</span>
            </x-slot:details>
            <div class="settings-row__fields settings-row__fields--inline">
                @if ($logoUrl)
                    <img class="branding__logo" src="{{ $logoUrl }}" alt="{{ __('Aktuelles Logo') }}" width="40" height="40">
                @else
                    <span class="branding__logo app-icon" aria-label="{{ __('Snowfox-Symbol') }}" role="img"></span>
                @endif
                <x-file-button accept="image/png,image/jpeg,image/webp" wire:model="logo">{{ $logoUrl ? __('Anderes Logo …') : __('Logo wählen …') }}</x-file-button>
                @if ($logoUrl)
                    <button type="button" class="button button--danger-quiet" wire:click="removeLogo"
                            wire:confirm="{{ __('Das eigene Logo entfernen? Dann erscheint wieder das Snowfox-Symbol.') }}">{{ __('Entfernen') }}</button>
                @endif
            </div>
        </x-settings.row>
    </x-settings.section>

    <form wire:submit="save">
        <x-settings.section :title="__('Name und Farbe')">
            <x-settings.row :label="__('Name der Instanz')" :hint="__('Im Browser-Tab, auf der Anmeldeseite, in Mails und in der Authenticator-App. Leer: :product.', ['product' => $product])">
                <input class="field__input settings-row__input" wire:model="name" maxlength="{{ \App\Settings\Branding::NAME_MAX }}" placeholder="{{ $product }}" aria-label="{{ __('Name der Instanz') }}">
            </x-settings.row>
            <x-settings.row :label="__('Farbe')" :hint="__('Für alle, die keine eigene Akzentfarbe gewählt haben – und auf der Anmeldeseite.')">
                <div class="accent-picker" role="radiogroup" aria-label="{{ __('Farbe der Instanz') }}">
                    @foreach ($accents as $option)
                        <button type="button" role="radio" @class(['accent-swatch', 'accent-swatch--on' => $accent === $option['id']])
                                aria-checked="{{ $accent === $option['id'] ? 'true' : 'false' }}" aria-label="{{ $option['label'] }}" title="{{ $option['label'] }}"
                                style="background: {{ $option['swatch'] }}" wire:click="$set('accent', '{{ $option['id'] }}')"></button>
                    @endforeach
                </div>
            </x-settings.row>
        </x-settings.section>

        <x-settings.section :title="__('Anmeldeseite')">
            <x-settings.row :label="__('Begrüßung')" stacked :hint="__('Ein paar Sätze unter „Anmelden“ – etwa wofür diese Instanz da ist und wen man fragt. Nur Text, Zeilenumbrüche bleiben.')">
                <textarea class="field__input branding__textarea" wire:model="welcome" rows="3" maxlength="{{ \App\Settings\Branding::WELCOME_MAX }}" aria-label="{{ __('Begrüßung auf der Anmeldeseite') }}"></textarea>
            </x-settings.row>
            <x-settings.row :label="__('Impressum')" error="imprintUrl" :hint="__('Adresse deiner Impressumsseite – erscheint unten auf der Anmeldeseite und im Handbuch.')">
                <input class="field__input settings-row__input" type="url" wire:model="imprintUrl" placeholder="https://example.org/impressum" aria-label="{{ __('Adresse des Impressums') }}">
            </x-settings.row>
            <x-settings.row :label="__('Datenschutz')" error="privacyUrl" :hint="__('Adresse deiner Datenschutzerklärung.')">
                <input class="field__input settings-row__input" type="url" wire:model="privacyUrl" placeholder="https://example.org/datenschutz" aria-label="{{ __('Adresse der Datenschutzerklärung') }}">
            </x-settings.row>
        </x-settings.section>

        <x-settings.section :title="__('Eigenes CSS')" :description="__('Für Fortgeschrittene: Regeln, die nach dem Stil der App kommen und ihn überschreiben – für alle, die mit dieser Instanz arbeiten.')">
            <x-settings.row label="CSS" stacked>
                <x-slot:details>
                    <span class="settings-row__hint">
                        {!! __('Auf eigene Gefahr: Was hier steht, kann die Oberfläche unbedienbar machen. Dann leeren und speichern – die Seite selbst bleibt immer erreichbar. Die Farben stehen als Variablen bereit, etwa :first oder :second.', ['first' => '<code>--bg-app</code>', 'second' => '<code>--radius-card</code>']) !!}
                    </span>
                </x-slot:details>
                <textarea class="field__input branding__textarea branding__css" wire:model="css" rows="8" spellcheck="false"
                          maxlength="{{ \App\Settings\Branding::CSS_MAX }}" placeholder=".note-card { border-radius: 4px; }" aria-label="{{ __('Eigenes CSS') }}"></textarea>
            </x-settings.row>
            <x-settings.row :label="__('Übernehmen')" :hint="__('Gilt sofort für alle – beim nächsten Laden der Seite.')">
                <button type="submit" class="button button--primary">{{ __('Speichern') }}</button>
            </x-settings.row>
        </x-settings.section>
    </form>
</div>
