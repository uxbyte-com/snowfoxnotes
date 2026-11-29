<div class="signin">
    <form class="signin__card" wire:submit="submit" x-data="{ password: $wire.entangle('password') }">
        <span class="dialog__icon app-icon" aria-hidden="true"></span>
        <h1 class="dialog__title">{{ __('Neues Passwort') }}</h1>

        @if (! $valid)
            <p class="dialog__text">
                {{ __('Dieser Link gilt nicht mehr – er war schon benutzt, ist abgelaufen oder wurde durch einen neueren ersetzt.') }}
            </p>
            <a href="{{ route('password.request') }}" class="button button--primary" wire:navigate>{{ __('Neuen Link anfordern') }}</a>
        @else
            <p class="dialog__text">
                {!! __('Leg ein neues Passwort für :name fest. Danach bist du auf allen Geräten abgemeldet und meldest dich mit dem neuen an.', ['name' => '<strong>'.e($name).'</strong>']) !!}
            </p>

            {{-- Lets password managers store the new password under the right account. --}}
            <input type="text" class="visually-hidden" autocomplete="username" value="{{ $name }}" readonly tabindex="-1" aria-hidden="true">
            <label class="field">
                <span class="field__label">{{ __('Neues Passwort') }}</span>
                <input class="field__input" type="password" x-model="password" autofocus autocomplete="new-password">
                <span class="field__hint" x-show="password.length > 0 && password.length < 8">{{ __('Mindestens 8 Zeichen.') }}</span>
            </label>

            @if ($error)
                <p class="dialog__text dialog__text--danger" role="alert">{{ $error }}</p>
            @endif

            <div class="dialog__actions">
                <button type="submit" class="button button--primary" wire:loading.attr="disabled" x-bind:disabled="password.length < 8">
                    <span wire:loading.remove wire:target="submit">{{ __('Passwort speichern') }}</span>
                    <span wire:loading wire:target="submit">{{ __('Einen Moment …') }}</span>
                </button>
            </div>
        @endif
        @include('layouts.partials.legal-links')
    </form>
</div>
