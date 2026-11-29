@use('App\Support\Format')
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    @unless ($enabled)
        {{-- Only admins get here while it is off – the others do not see the section. --}}
        <p class="dialog__text settings__problem">
            <x-icon name="info" class="settings__message-icon" /> {!! __('MCP ist auf dieser Instanz noch aus. Du schaltest es unter <strong>Diese Instanz → MCP-Server</strong> ein.') !!}
        </p>
    @else
        @if ($issued)
            <x-settings.section :title="__('Dein neuer Schlüssel')" class="settings-section--highlight" x-data="{ app: 'claude-code' }"
                                :description="__('Kopiere ihn jetzt. Er wird nur dieses eine Mal gezeigt – geht er verloren, erstellst du einfach einen neuen.')">
                <x-settings.row :label="__('Schlüssel')" stacked x-data="copyButton">
                    <div class="settings-row__fields settings-row__fields--inline">
                        <code class="secret-code" x-ref="text">{{ $issued }}</code>
                        <button type="button" class="button button--primary" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))">{{ __('Kopieren') }}</button>
                    </div>
                </x-settings.row>

                <x-settings.row :label="__('In deiner KI-App eintragen')" stacked>
                    <div class="connect-guide">
                        <div class="segmented" role="radiogroup" aria-label="{{ __('KI-App') }}">
                            @foreach (['claude-code' => 'Claude Code', 'claude-desktop' => 'Claude Desktop', 'json' => __('Cursor & andere')] as $app => $label)
                                <button type="button" role="radio" class="segmented__option"
                                        x-bind:class="{ 'segmented__option--on': app === @js($app) }"
                                        x-bind:aria-checked="String(app === @js($app))"
                                        x-on:click="app = @js($app)">{{ $label }}</button>
                            @endforeach
                        </div>

                        <div class="connect-guide__panel" x-show="app === 'claude-code'" x-data="copyButton">
                            <p class="settings-row__hint">{{ __('Im Terminal ausführen:') }}</p>
                            <pre class="code-snippet" x-ref="text">claude mcp add --transport http snowfox-notes {{ $endpoint }} --header "Authorization: Bearer {{ $issued }}"</pre>
                            <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Befehl kopieren'))">{{ __('Befehl kopieren') }}</button>
                        </div>

                        <div class="connect-guide__panel" x-show="app === 'claude-desktop'" x-cloak x-data="copyButton">
                            <p class="settings-row__hint">{!! __('In Claude Desktop unter Einstellungen → Entwickler → <em>Konfiguration bearbeiten</em> einfügen und Claude neu starten. Braucht Node.js auf dem Rechner.') !!}</p>
                            <pre class="code-snippet" x-ref="text">{{ json_encode(['mcpServers' => ['snowfox-notes' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization: Bearer '.$issued]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Konfiguration kopieren'))">{{ __('Konfiguration kopieren') }}</button>
                        </div>

                        <div class="connect-guide__panel" x-show="app === 'json'" x-cloak x-data="copyButton">
                            <p class="settings-row__hint">{{ __('Für Cursor, Windsurf und andere Apps, die MCP-Server mit Adresse und Kopfzeilen kennen:') }}</p>
                            <pre class="code-snippet" x-ref="text">{{ json_encode(['mcpServers' => ['snowfox-notes' => ['url' => $endpoint, 'headers' => ['Authorization' => 'Bearer '.$issued]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Konfiguration kopieren'))">{{ __('Konfiguration kopieren') }}</button>
                        </div>
                    </div>
                </x-settings.row>

                <x-settings.row :label="__('Eingetragen?')" :hint="__('Dann blende den Schlüssel aus. In der Liste unten steht er weiter – nur ohne den Schlüssel selbst.')">
                    <button type="button" class="button" wire:click="dismissIssued">{{ __('Ausblenden') }}</button>
                </x-settings.row>
            </x-settings.section>
        @endif

        <x-settings.section :title="__('Mit Anmeldung verbinden')" :description="__('Für claude.ai und ChatGPT – ohne Schlüssel zu kopieren.')">
            <x-settings.row :label="__('Adresse')" x-data="copyButton">
                <x-slot:details>
                    <span class="settings-row__hint">{{ __('Füge sie in deiner KI als eigenen Konnektor ein – in claude.ai unter Einstellungen → Konnektoren, in ChatGPT unter den Einstellungen für Apps und Konnektoren. Danach meldest du dich hier an und erlaubst den Zugriff.') }}</span>
                </x-slot:details>
                <code class="invite-code invite-code--small" x-ref="text">{{ $endpoint }}</code>
                <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))">{{ __('Kopieren') }}</button>
            </x-settings.row>
        </x-settings.section>

        <x-settings.section :title="__('Verbundene Apps')">
            @forelse ($tokens as $token)
                <x-settings.row :label="$token->name" wire:key="token-{{ $token->id }}"
                                :hint="implode(' · ', [$token->viaOAuth() ? __('Über Anmeldung') : __('Schlüssel …:hint', ['hint' => $token->hint]), $token->mayWrite() ? __('Lesen und ändern') : __('Nur lesen'), $token->last_used_at ? __('zuletzt benutzt :when', ['when' => Format::localized($token->last_used_at)->diffForHumans()]) : __('noch nie benutzt')])">
                    <button type="button" class="button button--danger-quiet" wire:click="revoke('{{ $token->id }}')"
                            wire:confirm="{{ __('Die Verbindung „:name“ trennen? Die App kommt dann nicht mehr herein.', ['name' => $token->name]) }}">{{ __('Trennen') }}</button>
                </x-settings.row>
            @empty
                <x-settings.row :label="__('Noch keine App verbunden')" :hint="__('Verbinde claude.ai oder ChatGPT oben per Anmeldung – oder erstelle unten einen Schlüssel.')" />
            @endforelse
        </x-settings.section>

        <x-settings.section :title="__('Mit Schlüssel verbinden')" :description="__('Für Claude Code, Claude Desktop, Cursor und andere Apps, die einen Schlüssel eintragen.')">
            <form wire:submit="create">
                <x-settings.row :label="__('Name')" :hint="__('Woran du ihn wiedererkennst, etwa „Claude am Laptop“.')">
                    <input class="field__input settings-row__input" wire:model="newName" maxlength="60" placeholder="{{ __('Claude am Laptop') }}" aria-label="{{ __('Name des Schlüssels') }}">
                </x-settings.row>
                @if ($user->canWrite())
                    <x-settings.row as="label" :label="__('Darf Notizen ändern')" :hint="__('Anlegen, bearbeiten, verschieben und in den Papierkorb legen. Sonst kann die KI nur suchen und lesen.')">
                        <input type="checkbox" class="switch" wire:model="newCanWrite">
                    </x-settings.row>
                @endif
                <x-settings.row :label="__('Erstellen')" :hint="__('Der Schlüssel erscheint danach einmal zum Kopieren.')">
                    <button type="submit" class="button button--primary">{{ __('Schlüssel erstellen') }}</button>
                </x-settings.row>
            </form>
        </x-settings.section>
        <p class="settings-section__footer settings-section__footer--standalone">
            {{ __('Die KI handelt mit den Rechten deines Kontos und sieht alle Notizen dieser Instanz. Was sie ändert, steht unter deinem Namen im Versionsverlauf.') }}
        </p>
    @endunless
</div>
