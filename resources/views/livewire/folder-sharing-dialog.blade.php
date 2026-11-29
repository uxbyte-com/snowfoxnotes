{{-- "Freigabe …" for a top-level folder (App\Livewire\FolderSharingDialog). Empty while closed. --}}
<div>
    @if ($folder)
        <div class="overlay overlay--dim" x-data="versionsDialog"
             x-on:keydown.escape.window="$wire.close()" x-on:click.self="$wire.close()">
            <form class="dialog sharing" role="dialog" aria-modal="true" aria-labelledby="sharing-title" tabindex="-1" wire:submit="save">
                <h2 class="dialog__title" id="sharing-title">{{ __('Wer sieht „:name“?', ['name' => $folder->name]) }}</h2>
                <p class="dialog__text">{{ __('Gilt für den Ordner mit allen Unterordnern und Notizen darin.') }}</p>

                <div class="sharing__modes" role="radiogroup" aria-label="{{ __('Wer den Ordner sieht') }}">
                    @foreach (['everyone' => [__('Alle auf dieser Instanz'), __('Wie bisher: jedes Konto sieht den Ordner.'), 'people'], 'private' => [__('Nur ich'), __('In der App sieht ihn niemand sonst – auch Admins nicht.'), 'lock'], 'people' => [__('Bestimmte Personen'), __('Du wählst, wer ihn liest oder bearbeitet.'), 'people']] as $value => [$label, $hint, $icon])
                        <label @class(['sharing__mode', 'sharing__mode--on' => $mode === $value])>
                            <input type="radio" class="visually-hidden" name="sharing-mode" value="{{ $value }}" wire:model.live="mode">
                            <x-icon :name="$icon" class="sharing__mode-icon" />
                            <span class="sharing__mode-text">
                                <span class="sharing__mode-label">{{ $label }}</span>
                                <span class="sharing__mode-hint">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                @if ($mode === 'people')
                    @if ($people->isEmpty())
                        <p class="dialog__text">{{ __('Auf dieser Instanz gibt es noch niemanden außer dir.') }}</p>
                    @else
                        <ul class="sharing__people">
                            @foreach ($people as $person)
                                <li class="sharing__person" wire:key="share-{{ $person->id }}">
                                    <span class="member__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($person->name, 0, 1)) }}</span>
                                    <span class="sharing__name">{{ $person->name }}</span>
                                    <select class="field__input sharing__level" wire:model="members.{{ $person->id }}" aria-label="{{ __('Zugriff für :name', ['name' => $person->name]) }}">
                                        <option value="">{{ __('Kein Zugriff') }}</option>
                                        <option value="read">{{ __('Lesen [Zugriff]') }}</option>
                                        @if ($person->canWrite())
                                            <option value="write">{{ __('Bearbeiten') }}</option>
                                        @endif
                                    </select>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif

                <p class="field__hint sharing__note">
                    {{ __('Die Freigabe regelt, wer den Ordner in der App sieht. Wer den Server betreibt, kommt technisch an alle Daten, und Admins können die ganze Instanz sichern – auch private Ordner.') }}
                </p>

                @if ($error)
                    <p class="dialog__text dialog__text--danger" role="alert">{{ $error }}</p>
                @endif

                <div class="dialog__actions">
                    <button type="button" class="button" wire:click="close">{{ __('Abbrechen') }}</button>
                    <button type="submit" class="button button--primary">{{ __('Übernehmen') }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
