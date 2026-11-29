<div class="signin">
    <form class="signin__card" wire:submit="submit" x-data="{ login: $wire.entangle('login') }">
        <span class="dialog__icon app-icon" aria-hidden="true"></span>
        <h1 class="dialog__title">{{ __('Passwort vergessen') }}</h1>

        @if (! $available)
            <p class="dialog__text">
                {{ __('Diese Instanz verschickt keine E-Mails. Bitte einen Admin, dir unter Einstellungen → Mitglieder ein neues Passwort zu setzen.') }}
            </p>
        @elseif ($sent)
            <p class="dialog__text" role="status">
                {{ __('Wenn zu diesem Namen oder dieser Adresse ein Konto mit bestätigter E-Mail-Adresse gehört, ist jetzt ein Link unterwegs. Er gilt :minutes Minuten. Schau auch im Spam-Ordner nach.', ['minutes' => $minutes]) }}
            </p>
            <p class="dialog__text field__hint">
                {{ __('Keine Mail? Dann hat das Konto keine bestätigte Adresse – ein Admin setzt dir unter Einstellungen → Mitglieder ein neues Passwort.') }}
            </p>
        @else
            <p class="dialog__text">
                {{ __('Gib deinen Namen oder deine E-Mail-Adresse ein. Ist für dein Konto eine bestätigte Adresse hinterlegt, schicken wir dir einen Link für ein neues Passwort.') }}
            </p>

            <label class="field">
                <span class="field__label">{{ __('Name oder E-Mail') }}</span>
                <input class="field__input" x-model="login" autofocus autocomplete="username" maxlength="254">
            </label>

            @if ($error)
                <p class="dialog__text dialog__text--danger" role="alert">{{ $error }}</p>
            @endif

            <div class="dialog__actions">
                <button type="submit" class="button button--primary" wire:loading.attr="disabled" x-bind:disabled="login.trim().length === 0">
                    <span wire:loading.remove wire:target="submit">{{ __('Link schicken') }}</span>
                    <span wire:loading wire:target="submit">{{ __('Einen Moment …') }}</span>
                </button>
            </div>
        @endif

        <a href="{{ route('login') }}" class="text-button signin__switch" wire:navigate>{{ __('Zurück zur Anmeldung') }}</a>
        @include('layouts.partials.legal-links')
    </form>
</div>
