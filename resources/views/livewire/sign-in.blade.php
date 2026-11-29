@php
    $creating = $needsSetup || $mode === 'register';
@endphp
<div class="signin">
    @if ($mode === 'code')
        {{-- Second step: the password was right, the code from the authenticator app follows. --}}
        <form class="signin__card" wire:submit="submitCode" x-data="{ code: $wire.entangle('code') }" wire:key="signin-code">
            <span class="dialog__icon app-icon" aria-hidden="true"></span>
            <h1 class="dialog__title">{{ __('Code eingeben') }}</h1>
            <p class="dialog__text">
                {{ __('Öffne deine Authenticator-App und gib den sechsstelligen Code für :name ein. Ohne Handy hilft einer deiner Wiederherstellungscodes.', ['name' => $branding->name()]) }}
            </p>

            <label class="field">
                <span class="field__label">{{ __('Code') }}</span>
                <input class="field__input signin__code" x-model="code" autofocus autocomplete="one-time-code"
                       inputmode="text" maxlength="20" placeholder="123456">
            </label>

            @if ($error)
                <p class="dialog__text dialog__text--danger" role="alert">{{ $error }}</p>
            @endif

            <div class="dialog__actions">
                <button type="submit" class="button button--primary" wire:loading.attr="disabled" x-bind:disabled="code.replace(/[\s-]/g, '').length < 6">
                    <span wire:loading.remove wire:target="submitCode">{{ __('Anmelden') }}</span>
                    <span wire:loading wire:target="submitCode">{{ __('Einen Moment …') }}</span>
                </button>
            </div>
            <button type="button" class="text-button signin__switch" wire:click="cancelCode">{{ __('Zurück') }}</button>
            @include('layouts.partials.legal-links')
        </form>
    @else
    <form class="signin__card" wire:submit="submit"
          x-data="{ name: $wire.entangle('form.name'), password: $wire.entangle('form.password'), code: $wire.entangle('form.code') }">
        <span class="dialog__icon app-icon" aria-hidden="true"></span>
        <h1 class="dialog__title">
            {{ $needsSetup ? __(':name einrichten', ['name' => $branding->name()]) : ($mode === 'register' ? __('Neues Konto') : __('Anmelden')) }}
        </h1>
        <p class="dialog__text">
            @if ($needsSetup)
                {!! __('Leg das erste Konto an. Den Zugangscode dafür findest du auf dem Server in der Datei :file – per FTP oder mit :command. Alle Konten dieser Instanz teilen sich denselben Notizbestand – der Name zeigt an, wer was geschrieben hat.', ['file' => '<code>'.e($setupFile).'</code>', 'command' => '<code>php artisan notes:invite-code</code>']) !!}
            @elseif ($mode === 'register')
                {{ __('Du brauchst den Zugangscode. Den bekommst du von einem Admin dieser Instanz.') }}
            @else
                {{ __('Melde dich mit deinem Namen oder deiner E-Mail-Adresse an.') }}
            @endif
        </p>

        {{-- A word of welcome from the instance (Einstellungen → Auftritt) – plain text, line breaks kept. --}}
        @if (! $creating && $branding->welcome() !== null)
            <p class="dialog__text signin__welcome">{!! nl2br(e($branding->welcome())) !!}</p>
        @endif

        @if ($status)
            <p class="dialog__text" role="status">{{ $status }}</p>
        @endif

        <label class="field">
            <span class="field__label">{{ $creating ? __('Name') : __('Name oder E-Mail') }}</span>
            <input class="field__input" x-model="name" autofocus autocomplete="username" maxlength="{{ $creating ? 40 : 254 }}">
            @if ($creating)
                <span class="field__hint" x-show="name.length > 0 && name.trim().length < 2">{{ __('Mindestens 2 Zeichen.') }}</span>
            @endif
        </label>

        <label class="field">
            <span class="field__label">{{ __('Passwort') }}</span>
            <input class="field__input" type="password" x-model="password"
                   autocomplete="{{ $creating ? 'new-password' : 'current-password' }}">
            @if ($creating)
                <span class="field__hint" x-show="password.length > 0 && password.length < 8">{{ __('Mindestens 8 Zeichen.') }}</span>
            @endif
        </label>

        @if ($creating)
            <label class="field">
                <span class="field__label">{{ __('E-Mail') }} <span class="field__optional">{{ __('(freiwillig)') }}</span></span>
                <input class="field__input" type="email" wire:model="form.email" autocomplete="email" maxlength="254">
                <span class="field__hint">{{ __('Damit kannst du ein vergessenes Passwort selbst zurücksetzen.') }}</span>
            </label>

            <label class="field">
                <span class="field__label">{{ __('Zugangscode') }}</span>
                <input class="field__input" x-model="code" placeholder="ABCD-2345"
                       x-on:input="code = $event.target.value.toUpperCase()">
            </label>
        @endif

        @if ($error)
            <p class="dialog__text dialog__text--danger" role="alert">{{ $error }}</p>
        @endif

        <div class="dialog__actions">
            <button type="submit" class="button button--primary" wire:loading.attr="disabled"
                    x-bind:disabled="name.trim().length < 2 || password.length < {{ $creating ? 8 : 1 }} {{ $creating ? '|| code.trim().length === 0' : '' }}">
                <span wire:loading.remove wire:target="submit">
                    {{ $needsSetup ? __('Einrichten') : ($mode === 'register' ? __('Konto anlegen') : __('Anmelden')) }}
                </span>
                <span wire:loading wire:target="submit">{{ __('Einen Moment …') }}</span>
            </button>
        </div>

        @if ($needsSetup)
            @unless ($secure)
                <p class="field__hint signin__note">
                    {{ __('Ohne HTTPS wandern Passwort und Notizen im Klartext durchs Netz.') }}
                </p>
            @endunless
        @else
            @if ($canReset && $mode !== 'register')
                <a href="{{ route('password.request') }}" class="text-button signin__switch" wire:navigate>{{ __('Passwort vergessen?') }}</a>
            @endif
            @if ($canRegister)
                <button type="button" class="text-button signin__switch" wire:click="toggleMode">
                    {{ $mode === 'register' ? __('Ich habe schon ein Konto') : __('Neues Konto anlegen') }}
                </button>
            @endif
        @endif
        @include('layouts.partials.legal-links')
    </form>
    @endif
</div>
