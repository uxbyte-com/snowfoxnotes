<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Profil')">
        <x-settings.row :label="__('Name')" :hint="__('Damit meldest du dich an. Er steht als Urheber in neuen Notizen.')">
            <input class="field__input settings-row__input" wire:model="name" maxlength="40" wire:blur="saveName" wire:keydown.enter="saveName" aria-label="{{ __('Name') }}">
        </x-settings.row>
        <x-settings.row :label="__('E-Mail')" stacked>
            <x-slot:details>
                @if ($user->email === null)
                    <span class="settings-row__hint">{{ __('Freiwillig. Damit setzt du ein vergessenes Passwort selbst zurück und kannst dich auch mit der Adresse anmelden.') }}</span>
                @elseif ($user->email_verified_at !== null)
                    <span class="settings-row__hint"><x-icon name="check" /> {{ __('Bestätigt – Links für ein neues Passwort kommen hier an.') }}</span>
                @else
                    <span class="settings-row__hint settings-row__hint--danger">
                        {{ __('Noch nicht bestätigt. Erst danach kommen Links für ein neues Passwort an.') }}
                    </span>
                @endif
            </x-slot:details>
            <form class="settings-row__fields settings-row__fields--inline" wire:submit="saveEmail">
                <input class="field__input settings-row__input" type="email" wire:model="email" maxlength="254" autocomplete="email" placeholder="{{ __('name@beispiel.de') }}" aria-label="{{ __('E-Mail-Adresse') }}">
                <button type="submit" class="button">{{ __('Speichern') }}</button>
                @if ($user->email !== null && $user->email_verified_at === null && $canMail)
                    <button type="button" class="button" wire:click="resendConfirmation">{{ __('Link erneut schicken') }}</button>
                @endif
            </form>
        </x-settings.row>
        {{-- Each language named in itself, so everyone finds theirs. --}}
        <x-settings.row label="Sprache · Language">
            <x-segmented label="Sprache · Language">
                @foreach (\App\Enums\Language::cases() as $option)
                    <x-segmented.option :checked="$language === $option" wire:click="setLanguage('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Sicherheit')">
        <form wire:submit="changePassword">
            <x-settings.row :label="__('Passwort ändern')" error="password.current" :hint="__('Mindestens 8 Zeichen. Deine anderen Geräte werden dabei abgemeldet.')" stacked>
                <div class="settings-row__fields">
                    <input class="field__input" type="password" wire:model="password.current" placeholder="{{ __('Bisheriges Passwort') }}" autocomplete="current-password" aria-label="{{ __('Bisheriges Passwort') }}">
                    <input class="field__input" type="password" wire:model="password.new" placeholder="{{ __('Neues Passwort') }}" autocomplete="new-password" aria-label="{{ __('Neues Passwort') }}">
                    <button type="submit" class="button button--primary">{{ __('Passwort ändern') }}</button>
                </div>
            </x-settings.row>
        </form>
    </x-settings.section>

    <x-settings.section :title="__('Zwei-Faktor-Anmeldung')"
                        :description="__('Nach dem Passwort fragt Snowfox nach einem Code aus einer Authenticator-App – etwa Aegis, Google Authenticator, 1Password oder Bitwarden. Wer nur dein Passwort kennt, kommt dann nicht herein.')">
        @if ($recoveryCodes)
            <x-settings.row :label="__('Deine Wiederherstellungscodes')" stacked class="settings-section--highlight">
                <x-slot:details>
                    <span class="settings-row__hint">
                        {{ __('Bewahre sie sicher auf, etwa in deinem Passwortmanager oder ausgedruckt. Jeder Code ersetzt einmal die App, falls dein Handy weg ist. Sie werden nur dieses eine Mal gezeigt.') }}
                    </span>
                </x-slot:details>
                <div x-data="copyButton">
                    <ul class="two-factor__codes" x-ref="text">
                        @foreach ($recoveryCodes as $recoveryCode)
                            <li>{{ $recoveryCode }}</li>
                        @endforeach
                    </ul>
                    <div class="settings-row__fields settings-row__fields--inline">
                        <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))">{{ __('Kopieren') }}</button>
                        <button type="button" class="button" wire:click="dismissRecoveryCodes">{{ __('Aufbewahrt – ausblenden') }}</button>
                    </div>
                </div>
            </x-settings.row>
        @endif

        @if ($user->hasTwoFactor())
            <x-settings.row :label="__('Eingeschaltet')"
                            :hint="__('Seit :date. :codes übrig.', ['date' => \App\Support\Format::fullDate($user->two_factor_confirmed_at), 'codes' => \App\Support\Format::count($recoveryCodesLeft, 'Wiederherstellungscode', 'Wiederherstellungscodes')])">
                <x-slot:details>
                    @if ($recoveryCodesLeft <= 2)
                        <span class="settings-row__hint settings-row__hint--danger">{{ __('Kaum noch Wiederherstellungscodes – lass dir neue geben.') }}</span>
                    @endif
                </x-slot:details>
            </x-settings.row>
            <x-settings.row :label="__('Mit deinem Passwort')" stacked :hint="__('Für neue Wiederherstellungscodes oder zum Ausschalten.')">
                <div class="settings-row__fields settings-row__fields--inline">
                    <input class="field__input" type="password" wire:model="twoFactorPassword" placeholder="{{ __('Dein Passwort') }}" autocomplete="current-password" aria-label="{{ __('Passwort') }}">
                    <button type="button" class="button" wire:click="renewRecoveryCodes">{{ __('Neue Codes') }}</button>
                    <button type="button" class="button button--danger-quiet" wire:click="disableTwoFactor"
                            wire:confirm="{{ __('Die Zwei-Faktor-Anmeldung ausschalten? Dann reicht wieder das Passwort.') }}">{{ __('Ausschalten') }}</button>
                </div>
            </x-settings.row>
        @elseif ($twoFactorQr)
            <x-settings.row :label="__('1. In der App hinzufügen')" stacked
                            :hint="__('Scanne den Code mit deiner Authenticator-App. Geht das nicht, tippe den Schlüssel von Hand ein.')">
                <div class="settings-row__fields">
                    <span class="two-factor__qr" role="img" aria-label="{{ __('QR-Code für die Authenticator-App') }}">{!! $twoFactorQr !!}</span>
                    <code class="invite-code invite-code--small">{{ $twoFactorKey }}</code>
                </div>
            </x-settings.row>
            <form wire:submit="confirmTwoFactor">
                <x-settings.row :label="__('2. Code bestätigen')" stacked :hint="__('Gib den sechsstelligen Code ein, den die App jetzt zeigt. Andere Geräte werden danach abgemeldet.')">
                    <div class="settings-row__fields settings-row__fields--inline">
                        <input class="field__input signin__code" wire:model="twoFactorCode" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" aria-label="{{ __('Code aus der App') }}">
                        <button type="submit" class="button button--primary">{{ __('Einschalten') }}</button>
                        <button type="button" class="button" wire:click="cancelTwoFactor">{{ __('Abbrechen') }}</button>
                    </div>
                </x-settings.row>
            </form>
        @else
            <x-settings.row :label="__('Ausgeschaltet')" :hint="__('Angemeldet wird nur mit dem Passwort.')">
                <button type="button" class="button" wire:click="startTwoFactor">{{ __('Einrichten') }}</button>
            </x-settings.row>
        @endif
    </x-settings.section>

    <x-settings.section :title="__('Sitzung')">
        {{-- Before the request goes out, the browser removes this account's offline data from the device. --}}
        <form method="POST" action="{{ route('logout') }}" x-data="logoutForm" x-on:submit.prevent="submit($el)">
            @csrf
            <x-settings.row :label="__('Angemeldet als :name', ['name' => $user->name])" :hint="__('Rolle: :role', ['role' => $user->role->label()])">
                <x-slot:details>
                    @unless ($secure)
                        <span class="settings-row__hint settings-row__hint--danger">{{ __('Ohne HTTPS gehen Passwort und Notizen unverschlüsselt durchs Netz.') }}</span>
                    @endunless
                </x-slot:details>
                <button type="submit" class="button"><x-icon name="logout" /> {{ __('Abmelden') }}</button>
            </x-settings.row>
        </form>
    </x-settings.section>

    <x-settings.section :title="__('Konto löschen')">
        {{-- A plain form like signing out: the browser clears this account's data from the device first. --}}
        <form method="POST" action="{{ route('account.destroy') }}" wire:ignore
              x-data="logoutForm({ title: @js(__('Konto endgültig löschen?')), text: @js(__('Dein Konto, dein Posteingang und deine Verbindungen verschwinden. Die Notizen bleiben für alle anderen erhalten. Das lässt sich nicht rückgängig machen.')), confirmLabel: @js(__('Konto löschen')) })"
              x-on:submit.prevent="submit($el)">
            @csrf
            <x-settings.row :label="__('Konto löschen')" stacked
                            :hint="__('Die Notizen bleiben erhalten – sie gehören allen auf dieser Instanz. Als Urheber steht weiter dein Name darin.')">
                <div class="settings-row__fields settings-row__fields--inline">
                    <input class="field__input" type="password" name="password" required placeholder="{{ __('Dein Passwort') }}" autocomplete="current-password" aria-label="{{ __('Passwort zur Bestätigung') }}">
                    <button type="submit" class="button button--danger-quiet">{{ __('Konto löschen') }}</button>
                </div>
            </x-settings.row>
        </form>
    </x-settings.section>
</div>
