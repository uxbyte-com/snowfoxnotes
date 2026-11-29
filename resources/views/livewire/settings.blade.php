<div class="settings" x-data="settingsPage"
     x-on:update-running.window="updateRunning = true; waitForVersion($event.detail.from)">
    <aside class="settings__nav" x-bind:data-hidden="compact && showPanel ? 'true' : null">
        <header class="pane__header">
            <a href="{{ route('home') }}" class="back-button back-button--always" wire:navigate>
                <x-icon name="chevronLeft" />
                <span>{{ __('Notizen') }}</span>
            </a>
        </header>
        <h1 class="settings__heading">{{ __('Einstellungen') }}</h1>
        <nav class="settings__list">
            @foreach ($groups as $group => $entries)
                <h2 class="settings__group">{{ $group }}</h2>
                @foreach ($entries as $entry)
                    <button type="button" wire:key="cat-{{ $entry->value }}"
                            class="settings__link" x-bind:class="{ 'settings__link--on': !compact && @js($entry === $active) }"
                            aria-current="{{ $entry === $active ? 'page' : 'false' }}"
                            wire:click="show('{{ $entry->value }}')" x-on:click="showPanel = true">
                        <x-icon :name="$entry->icon()" class="settings__link-icon" />
                        <span class="settings__link-text">
                            <span class="settings__link-label">{{ $entry->label() }}</span>
                            <span class="settings__link-hint">{{ $entry->hint($user, $newVersion) }}</span>
                        </span>
                        <x-icon name="chevronRight" class="settings__link-arrow" x-show="compact" />
                    </button>
                @endforeach
            @endforeach
            <a href="{{ route('help') }}" class="settings__link settings__link--help" wire:navigate>
                <x-icon name="info" class="settings__link-icon" />
                <span class="settings__link-text">
                    <span class="settings__link-label">{{ __('Hilfe') }}</span>
                    <span class="settings__link-hint">{{ __('Handbuch mit Bildern') }}</span>
                </span>
                <x-icon name="chevronRight" class="settings__link-arrow" x-show="compact" />
            </a>
        </nav>
    </aside>

    <section class="settings__panel" x-bind:data-hidden="compact && !showPanel ? 'ahead' : null">
        <header class="pane__header settings__panel-header">
            <button type="button" class="back-button back-button--always" x-show="compact" x-on:click="showPanel = false">
                <x-icon name="chevronLeft" />
                <span>{{ __('Einstellungen') }}</span>
            </button>
            <h2 class="pane__title settings__title">{{ $active->label() }}</h2>
        </header>

        <div class="pane__scroll settings__scroll">
            <p class="settings__intro">{{ $active->description($user) }}</p>
            @switch($active)
                @case(\App\Enums\SettingsCategory::Account)
                    <livewire:settings.account-panel wire:key="settings-account" />
                    @break
                @case(\App\Enums\SettingsCategory::Appearance)
                    @include('livewire.settings.appearance')
                    @break
                @case(\App\Enums\SettingsCategory::Reading)
                    @include('livewire.settings.reading')
                    @break
                @case(\App\Enums\SettingsCategory::Accessibility)
                    @include('livewire.settings.accessibility')
                    @break
                @case(\App\Enums\SettingsCategory::Workflow)
                    @include('livewire.settings.workflow', ['folders' => $folders, 'dailyTemplates' => $dailyTemplates, 'reminders' => $reminders])
                    @break
                @case(\App\Enums\SettingsCategory::Device)
                    @include('livewire.settings.device')
                    @break
                @case(\App\Enums\SettingsCategory::Connections)
                    <livewire:settings.connections-panel wire:key="settings-connections" />
                    @break
                @case(\App\Enums\SettingsCategory::Mcp)
                    <livewire:settings.mcp-panel wire:key="settings-mcp" />
                    @break
                @case(\App\Enums\SettingsCategory::Branding)
                    <livewire:settings.branding-panel wire:key="settings-branding" />
                    @break
                @case(\App\Enums\SettingsCategory::Members)
                    <livewire:settings.members-panel wire:key="settings-members" />
                    @break
                @case(\App\Enums\SettingsCategory::Invites)
                    <livewire:settings.invite-panel wire:key="settings-invites" />
                    @break
                @case(\App\Enums\SettingsCategory::Mail)
                    <livewire:settings.mail-panel wire:key="settings-mail" />
                    @break
                @case(\App\Enums\SettingsCategory::TextRecognition)
                    <livewire:settings.text-recognition-panel wire:key="settings-text-recognition" />
                    @break
                @case(\App\Enums\SettingsCategory::Assistant)
                    @if (auth()->user()->isAdmin())
                        <livewire:settings.assistant-panel wire:key="settings-assistant" />
                    @endif
                    @can('ai')
                        @include('livewire.settings.assistant-device')
                    @endcan
                    @break
                @case(\App\Enums\SettingsCategory::Data)
                    <livewire:settings.data-panel wire:key="settings-data" />
                    @break
                @case(\App\Enums\SettingsCategory::Backup)
                    <livewire:settings.backup-panel wire:key="settings-backup" />
                    @break
                @case(\App\Enums\SettingsCategory::System)
                    <livewire:settings.system-panel wire:key="settings-system" />
                    @break
            @endswitch
        </div>
    </section>
</div>
