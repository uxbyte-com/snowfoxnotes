<div class="pane sidebar" wire:ignore.self
     x-bind:data-open="compact && drawer ? 'true' : null"
     x-bind:inert="compact && !drawer"
     x-bind:tabindex="compact && drawer ? -1 : null">
    {{-- The tree for the move menu. Not on the root element: that one is not morphed. --}}
    <div hidden data-folder-tree="{{ json_encode($tree) }}"></div>
    {{-- Icon and name are chosen per device (Settings → Darstellung); the server renders the defaults. --}}
    <header class="brand">
        <span class="brand__icon app-icon" aria-hidden="true"></span>
        <span class="brand__text">
            <h1 class="brand__name" x-text="$store.prefs.appName">Snowfox Notes</h1>
            {{-- The slogan stays English in every language – it is a name, not a sentence. --}}
            <span class="brand__tagline">Own your notes</span>
        </span>
    </header>

    @can('write')
        <button type="button" class="create-button" aria-label="{{ __('Neu anlegen') }}" aria-haspopup="menu"
                x-on:click="NotesApp.menus.create($wire, $event.currentTarget)">
            <x-icon name="plus" />
            <span>{{ __('Neu') }}</span>
            <x-icon name="chevronDown" class="create-button__chevron" />
        </button>
    @endcan

    <div class="pane__scroll sidebar__scroll" data-dnd-scroll>
        @if ($people > 1 || $hasInbox)
            <x-sidebar.smart-row icon="inbox" :label="__('Posteingang')" :count="$unseen" :badge="true" view="inbox" row="inbox" :active="$selection->is(\App\Enums\SelectionKind::Inbox)" />
        @endif
        <x-sidebar.smart-row icon="notes" :label="__('Alle Notizen')" :count="$total" view="all" zone="root-notes" :active="$selection->is(\App\Enums\SelectionKind::All)" />
        <x-sidebar.smart-row icon="pin" :label="__('Angeheftet')" :count="$pinned" view="pinned" row="pinned" :active="$selection->is(\App\Enums\SelectionKind::Pinned)" />
        <x-sidebar.smart-row icon="calendar" :label="__('Kalender')" view="calendar" row="calendar" :active="$selection->is(\App\Enums\SelectionKind::Calendar)" />
        @can('write')
            <x-sidebar.smart-row icon="template" :label="__('Vorlagen')" view="templates" row="templates" :active="$selection->is(\App\Enums\SelectionKind::Templates)" />
        @endcan
        <x-sidebar.smart-row icon="image" :label="__('Mediathek')" view="media" row="media" :active="$selection->is(\App\Enums\SelectionKind::Media)" />
        <x-sidebar.smart-row icon="trash" :label="__('Papierkorb')" :count="$trash" view="trash" zone="trash" :active="$selection->is(\App\Enums\SelectionKind::Trash)" />
        <button type="button" class="row" data-row="offline" x-bind:class="{ 'row--active': $store.offline.showing }"
                x-show="$store.offline.count > 0" x-cloak
                x-on:click="$store.offline.openManager()">
            <x-icon name="offlineOn" class="row__icon" />
            <span class="row__label">{{ __('Offline verfügbar') }}</span>
            <span class="row__count" x-text="($store.offline.everything ? $store.offline.state.covered.length : $store.offline.count) || ''"></span>
        </button>

        <h2 class="sidebar__section-title" data-dnd-zone="root-folders" data-dnd-edges="into">
            {{ __('Ordner') }}
            <span class="sidebar__drop-hint" x-show="$store.drag.kind === 'folder'" x-cloak>{{ __('Oberste Ebene') }}</span>
        </h2>

        @if ($byParent->get('', collect())->isEmpty())
            @can('write')
                <button type="button" class="row row--muted" wire:click="addFolder">
                    <x-icon name="plus" class="row__icon" />
                    <span class="row__label">{{ __('Ordner anlegen') }}</span>
                </button>
            @endcan
        @else
            @foreach ($byParent->get('', collect()) as $folder)
                <x-sidebar.folder-row :$folder :children="$byParent" :$expanded :$selection :$renaming :$counts :$rights />
            @endforeach
        @endif

        @if ($labels->isNotEmpty())
            <h2 class="sidebar__section-title">{{ __('Labels') }}</h2>
            @foreach ($labels as $label)
                @php($labelView = \App\Support\Selection::tagged($label['name'])->key())
                <div wire:key="label-{{ $label['name'] }}"
                     @class(['row', 'row--active' => $selection->is(\App\Enums\SelectionKind::Tag, $label['name'])])
                     role="button" tabindex="0"
                     x-on:click="NotesApp.select(@js($labelView))"
                     x-on:keydown.enter.prevent="NotesApp.select(@js($labelView))"
                     x-on:keydown.space.prevent="NotesApp.select(@js($labelView))"
                     x-on:contextmenu.prevent="NotesApp.menus.label($wire, $event, @js($label))"
                     x-on:pointerdown="NotesApp.longPress($event, (point) => NotesApp.menus.label($wire, point, @js($label)))">
                    <x-icon name="tag" class="row__icon" />
                    <span class="row__label">{{ $label['name'] }}</span>
                    <span class="row__count">{{ $label['count'] ?: '' }}</span>
                    @can('write')
                        <button type="button" class="row__more" data-dnd-ignore aria-label="{{ __('Optionen für :name', ['name' => $label['name']]) }}"
                                x-on:click.stop="NotesApp.menus.label($wire, $event.currentTarget, @js($label))">
                            <x-icon name="ellipsis" />
                        </button>
                    @endcan
                </div>
            @endforeach
        @endif
    </div>

    <div class="sidebar__footer">
        <span class="sync-badge sync-badge--offline" x-show="!$store.net.online" x-cloak>
            <span class="sync-badge__dot"></span>
            {{ __('Ohne Verbindung') }}
        </span>
        <span class="sync-badge sync-badge--syncing" x-show="$store.net.online && $store.offline.pending > 0" x-cloak
              x-text="@js(__(':count offline geändert – wird abgeglichen …')).replace(':count', $store.offline.pending)"></span>
        <a href="{{ route('settings') }}" class="text-button" wire:navigate>
            <x-icon name="gear" />
            <span>{{ __('Einstellungen') }}</span>
            @if ($newVersion)
                <span class="update-dot" title="{{ __('Fassung :version ist erschienen – Einstellungen → System', ['version' => $newVersion->version]) }}"></span>
                <span class="visually-hidden">{{ __('– neue Fassung :version', ['version' => $newVersion->version]) }}</span>
            @endif
        </a>
        <a href="{{ route('help') }}" class="text-button" wire:navigate>
            <x-icon name="info" />
            <span>{{ __('Hilfe') }}</span>
        </a>
    </div>
</div>
