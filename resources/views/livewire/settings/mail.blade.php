<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    @if ($suggestedUrl)
        <p class="dialog__text settings__problem">
            <x-icon name="info" class="settings__message-icon" />
            <span>{!! __('In der :env fehlt :key. Links in Mails – etwa für ein neues Passwort – nehmen ihre Adresse dann aus der Anfrage, und die lässt sich fälschen. Trag sie dort ein: :line', ['env' => '<code>.env</code>', 'key' => '<code>APP_URL</code>', 'line' => '<code>APP_URL='.e($suggestedUrl).'</code>']) !!}</span>
        </p>
    @endif

    @if ($fromEnv)
        <p class="dialog__text">
            {!! __('Der Versand ist schon über die :env eingerichtet (:mailer). Zugangsdaten hier gehen vor.', ['env' => '<code>.env</code>', 'mailer' => '<code>MAIL_MAILER</code>']) !!}
        </p>
    @endif

    <form wire:submit="save">
        <x-settings.section :title="__('SMTP-Server')"
                            :description="__('Die Zugangsdaten bekommst du von deinem Webspace- oder Mail-Anbieter – oft dieselben wie für dein Mailprogramm.')">
            <x-settings.row :label="__('Server')" error="host">
                <input class="field__input settings-row__input" wire:model="host" placeholder="smtp.example.org" autocomplete="off" aria-label="{{ __('SMTP-Server') }}">
            </x-settings.row>
            <x-settings.row :label="__('Verschlüsselung')" error="security" :hint="__('Unverschlüsselt geht es nicht – sonst liefe das Passwort lesbar durchs Netz.')">
                <x-segmented :label="__('Verschlüsselung')">
                    @foreach ($securities as $option)
                        <x-segmented.option :checked="$security === $option->value" wire:click="$set('security', '{{ $option->value }}')">
                            {{ $option->label() }} · {{ $option->defaultPort() }}
                        </x-segmented.option>
                    @endforeach
                </x-segmented>
            </x-settings.row>
            <x-settings.row :label="__('Port')" error="port">
                <input class="field__input settings-row__input" type="number" min="1" max="65535" wire:model="port" aria-label="{{ __('Port') }}">
            </x-settings.row>
            <x-settings.row :label="__('Benutzername')" error="username" :hint="__('Meist die vollständige Adresse des Postfachs.')">
                <input class="field__input settings-row__input" wire:model="username" autocomplete="off" aria-label="{{ __('Benutzername') }}">
            </x-settings.row>
            <x-settings.row :label="__('Passwort')" :hint="$hasPassword ? __('Verschlüsselt hinterlegt. Leer lassen, um es zu behalten.') : __('Wird verschlüsselt auf dem Server gespeichert.')">
                <input class="field__input settings-row__input" type="password" wire:model="password" autocomplete="new-password"
                       placeholder="{{ $hasPassword ? '••••••••' : '' }}" aria-label="{{ __('Passwort') }}">
            </x-settings.row>
        </x-settings.section>

        <x-settings.section :title="__('Absender')">
            <x-settings.row :label="__('Adresse')" error="fromAddress" :hint="__('Leer: der Benutzername. Viele Anbieter verschicken nur unter der eigenen Adresse.')">
                <input class="field__input settings-row__input" type="email" wire:model="fromAddress" placeholder="{{ __('notizen@example.org') }}" aria-label="{{ __('Absender-Adresse') }}">
            </x-settings.row>
            <x-settings.row :label="__('Name')" :hint="__('Leer: der Name der Instanz.')">
                <input class="field__input settings-row__input" wire:model="fromName" maxlength="100" placeholder="Snowfox Notes" aria-label="{{ __('Absender-Name') }}">
            </x-settings.row>
            <x-settings.row :label="__('Übernehmen')">
                <button type="submit" class="button button--primary">{{ __('Speichern') }}</button>
            </x-settings.row>
        </x-settings.section>
    </form>

    <x-settings.section :title="__('Ausprobieren')">
        <form wire:submit="sendTest">
            <x-settings.row :label="__('Testmail an')" error="testTo">
                <div class="settings-row__fields settings-row__fields--inline">
                    <input class="field__input" type="email" wire:model="testTo" placeholder="{{ __('du@example.org') }}" aria-label="{{ __('Empfänger der Testmail') }}">
                    <button type="submit" class="button" wire:loading.attr="disabled" wire:target="sendTest">
                        <span wire:loading.remove wire:target="sendTest">{{ __('Schicken') }}</span>
                        <span wire:loading wire:target="sendTest">{{ __('Einen Moment …') }}</span>
                    </button>
                </div>
            </x-settings.row>
        </form>
        @if ($configured)
            <x-settings.row :label="__('Zugangsdaten entfernen')" :hint="__('Danach verschickt Snowfox keine Mails mehr – „Passwort vergessen“ ist dann aus.')">
                <button type="button" class="button button--danger-quiet" wire:click="forget"
                        wire:confirm="{{ __('Die SMTP-Zugangsdaten entfernen?') }}">{{ __('Entfernen') }}</button>
            </x-settings.row>
        @endif
    </x-settings.section>
</div>
