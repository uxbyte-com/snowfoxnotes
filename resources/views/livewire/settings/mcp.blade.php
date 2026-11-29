@use('App\Support\Format')
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Zugang')">
        <x-settings.row as="label" :label="__('KI-Apps zulassen')"
                        :hint="__('Erlaubt Verbindungen über MCP. Jede App handelt mit den Rechten des Kontos, dem ihr Schlüssel gehört.')">
            <input type="checkbox" class="switch" @checked($enabled) wire:change="setEnabled($event.target.checked)">
        </x-settings.row>
        <x-settings.row :label="__('Adresse des Servers')" x-data="copyButton">
            <code class="invite-code invite-code--small" x-ref="text">{{ $endpoint }}</code>
            <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))">{{ __('Kopieren') }}</button>
        </x-settings.row>
        <x-slot:footer>{{ __('Verbinden tut jedes Konto selbst unter Persönlich → Verbindungen – per Anmeldung (claude.ai, ChatGPT) oder mit einem Schlüssel.') }}</x-slot:footer>
    </x-settings.section>

    <x-settings.section :title="__('Alle Verbindungen')" :description="__('Von allen Konten dieser Instanz. Du kannst jede davon trennen.')">
        @forelse ($tokens as $token)
            <x-settings.row :label="$token->name.' · '.$token->user->name" wire:key="token-{{ $token->id }}"
                            :hint="implode(' · ', [$token->viaOAuth() ? __('Über Anmeldung') : __('Schlüssel'), $token->mayWrite() ? __('Lesen und ändern') : __('Nur lesen'), $token->last_used_at ? __('zuletzt benutzt :when', ['when' => Format::localized($token->last_used_at)->diffForHumans()]) : __('noch nie benutzt')])">
                <button type="button" class="button button--danger-quiet" wire:click="revoke('{{ $token->id }}')"
                        wire:confirm="{{ __('Die Verbindung „:name“ von :owner trennen?', ['name' => $token->name, 'owner' => $token->user->name]) }}">{{ __('Trennen') }}</button>
            </x-settings.row>
        @empty
            <x-settings.row :label="__('Noch keine Verbindungen')" :hint="__('Sobald jemand eine KI-App verbindet, steht sie hier.')" />
        @endforelse
    </x-settings.section>
</div>
