<div class="signin">
    <form class="signin__card share" wire:submit="save">
        <span class="dialog__icon app-icon" aria-hidden="true"></span>
        <h1 class="dialog__title">{{ __('Als Notiz speichern') }}</h1>

        @if ($draft === null || $draft->isEmpty())
            @if ($draft?->skippedNotice() !== null)
                <p class="dialog__text dialog__text--danger" role="alert">{{ $draft->skippedNotice() }}</p>
            @else
                <p class="dialog__text">
                    {{ __('Hier landet, was du auf dem Handy über „Teilen“ an :name schickst – ein Link, ein Text, Fotos oder Dateien. Gerade liegt nichts bereit.', ['name' => $branding->name()]) }}
                </p>
            @endif
            <div class="dialog__actions">
                <a href="{{ route('home') }}" class="button button--primary" wire:navigate>{{ __('Zu den Notizen') }}</a>
            </div>
        @else
            <label class="field">
                <span class="field__label">{{ __('Titel') }}</span>
                <input class="field__input" wire:model="title" maxlength="500" autofocus>
            </label>

            <label class="field">
                <span class="field__label">{{ __('Text') }}</span>
                <textarea class="field__input share__text" wire:model="text" rows="4" placeholder="{{ __('Ein paar Worte dazu …') }}"></textarea>
                @if ($draft->url !== '' && ! str_contains($text, $draft->url))
                    <span class="field__hint share__link">{{ __('Dazu der Link: :url', ['url' => $draft->url]) }}</span>
                @endif
            </label>

            @if ($files->isNotEmpty())
                <ul class="share__files" aria-label="{{ __('Geteilte Dateien') }}">
                    @foreach ($files as $file)
                        <li class="share__file">
                            @if ($file->isImage())
                                <img src="{{ $file->url() }}" alt="" class="share__thumb" loading="lazy">
                            @else
                                <x-icon name="attach" class="share__file-icon" />
                            @endif
                            <span class="share__file-name">{{ $file->name }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($draft->skippedNotice() !== null)
                <p class="field__hint dialog__text--danger">{{ $draft->skippedNotice() }}</p>
            @endif

            <label class="field">
                <span class="field__label">{{ __('Ordner [eins]') }}</span>
                <select class="field__input" wire:model="folder">
                    <option value="">{{ __('Oberste Ebene') }}</option>
                    @foreach ($folders as $id => $path)
                        <option value="{{ $id }}">{{ $path }}</option>
                    @endforeach
                </select>
            </label>

            <div class="dialog__actions">
                <button type="button" class="button" wire:click="discard">{{ __('Verwerfen') }}</button>
                <button type="submit" class="button button--primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save">{{ __('Als Notiz speichern') }}</span>
                    <span wire:loading wire:target="save">{{ __('Einen Moment …') }}</span>
                </button>
            </div>
        @endif
    </form>
</div>
