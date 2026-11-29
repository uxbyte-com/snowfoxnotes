{{-- "Als Paket weitergeben": chosen templates with their images in one file – for a shop, a colleague, another instance. --}}
<div class="overlay overlay--dim" x-data="versionsDialog"
     x-on:keydown.escape.window="$wire.cancelExport()" x-on:click.self="$wire.cancelExport()">
    <form class="dialog template-export" role="dialog" aria-modal="true" aria-labelledby="template-export-title" tabindex="-1" wire:submit="downloadPackage">
        <h2 class="dialog__title" id="template-export-title">{{ __('Als Paket weitergeben') }}</h2>
        <p class="dialog__text">{{ __('Ausgewählte Vorlagen mit ihren Bildern und Anhängen in einer Datei.') }}</p>
        <label class="field">
            <span class="field__label">{{ __('Name des Pakets') }}</span>
            <input class="field__input" wire:model="exportName" maxlength="100" required aria-label="{{ __('Name des Pakets') }}">
            <span class="field__hint">{{ __('Daraus entsteht auch die Kennung, an der eine neuere Fassung das Paket wiedererkennt.') }}</span>
        </label>
        <label class="field">
            <span class="field__label">{{ __('Beschreibung') }}</span>
            <textarea class="field__input templates__textarea" wire:model="exportDescription" rows="2" maxlength="500" aria-label="{{ __('Beschreibung des Pakets') }}"></textarea>
        </label>
        <label class="field">
            <span class="field__label">{{ __('Von') }}</span>
            <input class="field__input" wire:model="exportAuthor" maxlength="100" aria-label="{{ __('Von wem das Paket ist') }}">
        </label>
        <fieldset class="field template-export__choice">
            <legend class="field__label">{{ __('Vorlagen') }}</legend>
            <div class="templates__choice">
                @foreach ($templates as $template)
                    <label class="templates__choice-item" wire:key="export-{{ $template->id }}">
                        <input type="checkbox" wire:model="exportIds" value="{{ $template->id }}"> {{ $template->name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        @error('exportIds') <p class="settings__problem" role="alert">{{ __('Wähle mindestens eine Vorlage.') }}</p> @enderror
        <div class="dialog__actions">
            <button type="button" class="button" wire:click="cancelExport">{{ __('Abbrechen') }}</button>
            <button type="submit" class="button button--primary"><x-icon name="download" /> {{ __('Paket herunterladen') }}</button>
        </div>
    </form>
</div>
