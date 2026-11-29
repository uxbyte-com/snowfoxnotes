@php
    use App\Support\Format;
    use App\Support\Text\Highlight;

    $searching = trim($search) !== '';
    $isTrash = $selection->is(\App\Enums\SelectionKind::Trash);
    $isMedia = $selection->is(\App\Enums\SelectionKind::Media);
    $isInbox = $selection->is(\App\Enums\SelectionKind::Inbox);
    $isCalendar = $selection->is(\App\Enums\SelectionKind::Calendar);
    $listsNotes = $selection->listsNotes();
    $notesCollection = $notes ?? collect();
    $pinnedNotes = $notesCollection->where('pinned', true);
    $grouped = $listsNotes && ! $isTrash && ! $selection->is(\App\Enums\SelectionKind::Pinned) && $pinnedNotes->isNotEmpty();
    $showLocation = ! $selection->is(\App\Enums\SelectionKind::Folder);
    // Readers see everything but create and change nothing.
@endphp
<div class="pane notelist" wire:ignore.self
     x-data="noteList"
     x-on:pick-pdf.window="$refs.pdfInput.click()"
     x-bind:class="{ 'notelist--plus': compact && meta.creatable && selected === null }"
     x-bind:data-hidden="paneState('list')"
     x-bind:data-selecting="selected !== null ? 'true' : null">

    {{-- What the browser needs to know about the list. Not on the root element: that one is not morphed. --}}
    <div hidden data-list-meta
         data-view="{{ $selection->key() }}"
         data-creatable="{{ ($listsNotes || $isCalendar) && ! $isTrash && $canWrite ? '1' : '0' }}"
         data-ids="{{ json_encode($notesCollection->pluck('id')) }}"
         data-pinned="{{ json_encode($pinnedNotes->pluck('id')->values()) }}"
         data-templates="{{ json_encode($templates) }}"
         x-init="readMeta()"></div>

    {{-- Header: a separate one in selection mode --}}
    <header class="pane__header" x-show="selected !== null" x-cloak>
        <button type="button" class="text-button" x-on:click="toggleAll()"
                x-text="selected && selected.length === meta.ids.length && meta.ids.length > 0 ? @js(__('Keine')) : @js(__('Alle'))"></button>
        <h2 class="pane__title" x-text="!selected || selected.length === 0 ? @js(__('Nichts ausgewählt')) : @js(__(':count ausgewählt')).replace(':count', selected.length)"></h2>
        <div class="pane__spacer"></div>
        <button type="button" class="text-button text-button--strong" x-on:click="endSelection()">{{ __('Fertig') }}</button>
    </header>

    <header class="pane__header" x-show="selected === null">
        <button type="button" class="icon-button icon-button--quiet drawer-button" title="{{ __('Ordner') }}" aria-label="{{ __('Ordner öffnen') }}"
                x-bind:aria-expanded="drawer" x-on:click="drawer = true">
            <x-icon name="burger" />
        </button>
        <h2 class="pane__title">{{ $title }}</h2>
        <div class="pane__spacer"></div>
        @if ($listsNotes && ! $isTrash)
            <button type="button" class="icon-button icon-button--quiet" title="{{ __('Sortierung') }}" aria-label="{{ __('Sortierung') }}"
                    x-on:click="NotesApp.menus.sort($wire, $event.currentTarget, @js($sort))">
                <x-icon name="sort" />
            </button>
        @endif
        @if ($listsNotes && $notesCollection->isNotEmpty())
            <button type="button" class="icon-button icon-button--quiet" title="{{ __('Auswählen') }}" aria-label="{{ __('Mehrere auswählen') }}"
                    x-on:click="selected = []">
                <x-icon name="select" />
            </button>
        @endif
        {{-- Readers: nothing to empty, nothing to create --}}
        @can('write')
            @if ($isTrash)
                <button type="button" class="icon-button icon-button--danger" title="{{ __('Papierkorb leeren') }}" aria-label="{{ __('Papierkorb leeren') }}"
                        @disabled($notesCollection->isEmpty() && $trashedFolders->isEmpty())
                        x-on:click="NotesApp.actions.emptyTrash($wire, {{ $notesCollection->count() }})">
                    <x-icon name="trash" />
                </button>
            @elseif ($listsNotes)
                @if ($templates->isNotEmpty())
                    <button type="button" class="icon-button icon-button--quiet" title="{{ __('Vorlagen') }}" aria-label="{{ __('Vorlagen') }}"
                            x-on:click="NotesApp.menus.templates($wire, $event.currentTarget)">
                        <x-icon name="template" />
                    </button>
                @endif
                <button type="button" class="icon-button icon-button--quiet" title="{{ __('PDF hochladen') }}" aria-label="{{ __('PDF hochladen') }}"
                        x-on:click="$refs.pdfInput.click()">
                    <x-icon name="upload" />
                </button>
            @endif
        @endcan
    </header>

    <input type="file" accept="application/pdf,.pdf" multiple class="visually-hidden" x-ref="pdfInput"
           x-on:change="uploadPdfs([...$event.target.files]); $event.target.value = ''">

    @if ($listsNotes)
        <div class="search" x-show="selected === null">
            <div class="search__field">
                <x-icon name="search" />
                <input class="search__input" type="search" placeholder="{{ __('Titel, Inhalt, Label …') }}" wire:model.live.debounce.250ms="search"
                       x-on:keydown.escape="$wire.set('search', '')">
                @if ($searching)
                    <button type="button" class="icon-button icon-button--quiet icon-button--tiny"
                            aria-label="{{ __('Suche löschen') }}" wire:click="$set('search', '')">
                        <x-icon name="close" />
                    </button>
                @endif
            </div>
            @if ($searching && ! $selection->is(\App\Enums\SelectionKind::All))
                <button type="button" class="search__scope" aria-pressed="{{ $everywhere ? 'true' : 'false' }}"
                        wire:click="$toggle('everywhere')">
                    <x-icon :name="$everywhere ? 'notes' : 'folder'" />
                    {{ $everywhere ? __('Überall') : __('Nur in „:title“', ['title' => $title]) }}
                </button>
            @endif
        </div>
    @endif

    <div class="pane__scroll" data-dnd-scroll
         x-on:contextmenu="listMenu($event)"
         x-on:dragover="fileDragOver($event)"
         x-on:dragleave="fileDragLeave($event)"
         x-on:drop="fileDrop($event)">

        <p class="notelist__drop" aria-live="polite" x-show="notice" x-cloak>
            <x-icon name="download" />
            <span x-text="notice"></span>
        </p>

        @if ($isMedia)
            @include('livewire.note-list.media')
        @elseif ($isInbox)
            @include('livewire.note-list.inbox')
        @elseif ($isCalendar)
            @include('livewire.note-list.calendar')
        @else
            @if ($isTrash && ($notesCollection->isNotEmpty() || $trashedFolders->isNotEmpty()))
                <p class="notelist__hint">
                    <x-icon name="clock" />
                    @if ($trashDays > 0)
                        {{ __('Nach :days Tagen im Papierkorb wird endgültig gelöscht.', ['days' => $trashDays]) }}
                    @else
                        {{ __('Der Papierkorb leert sich nicht von selbst.') }}
                    @endif
                </p>
            @endif

            @if ($trashedFolders->isNotEmpty())
                <div class="notelist__items">
                    <h3 class="notelist__group-title">{{ __('Ordner') }}</h3>
                    @foreach ($trashedFolders as $folder)
                        @php $contained = (int) ($trashedWith[$folder->id] ?? 0); @endphp
                        <div class="trashed-folder" wire:key="tf-{{ $folder->id }}">
                            <x-icon :name="$folder->iconName()" class="folder-color" style="--folder-color: {{ $folder->colorValue() }}" />
                            <span class="trashed-folder__text">
                                <span class="trashed-folder__name">{{ $folder->name }}</span>
                                <span class="trashed-folder__meta">
                                    {{ Format::listDate($folder->deleted_at) }}{{ $contained > 0 ? ' · '.Format::count($contained, 'Notiz', 'Notizen') : '' }}
                                </span>
                            </span>
                            @can('write')
                                <button type="button" class="icon-button" title="{{ __('Wiederherstellen') }}" aria-label="{{ __('Ordner :name wiederherstellen', ['name' => $folder->name]) }}"
                                        wire:click="restoreFolder('{{ $folder->id }}')">
                                    <x-icon name="restore" />
                                </button>
                                <button type="button" class="icon-button icon-button--danger" title="{{ __('Endgültig löschen') }}" aria-label="{{ __('Ordner :name endgültig löschen', ['name' => $folder->name]) }}"
                                        x-on:click="NotesApp.actions.destroyFolder($wire, @js($folder->id), @js($folder->name))">
                                    <x-icon name="trash" />
                                </button>
                            @endcan
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($notesCollection->isEmpty() && $trashedFolders->isEmpty())
                <x-empty-state :icon="$searching ? 'search' : ($isTrash ? 'trash' : 'note')"
                               :title="$searching ? __('Keine Treffer') : ($isTrash ? __('Papierkorb ist leer') : __('Keine Notizen'))"
                               :text="$searching ? __('Andere Suchbegriffe versuchen.') : ($isTrash ? __('Gelöschte Notizen erscheinen hier und lassen sich wiederherstellen.') : ($canWrite ? __('Oben rechts eine neue Notiz anlegen.') : __('Hier gibt es noch nichts zu lesen.')))" />
            @elseif ($notesCollection->isNotEmpty())
                <div class="notelist__items">
                    @if ($isTrash && $trashedFolders->isNotEmpty())
                        <h3 class="notelist__group-title">{{ __('Notizen') }}</h3>
                    @endif
                    @if ($grouped)
                        <h3 class="notelist__group-title">{{ __('Angeheftet') }}</h3>
                        @foreach ($pinnedNotes as $item)
                            <x-note-card :note="$item" :$search :active="$note === $item->id" :$folderPaths :$showLocation />
                        @endforeach
                        @if ($notesCollection->where('pinned', false)->isNotEmpty())
                            <h3 class="notelist__group-title">{{ __('Notizen') }}</h3>
                        @endif
                        @foreach ($notesCollection->where('pinned', false) as $item)
                            <x-note-card :note="$item" :$search :active="$note === $item->id" :$folderPaths :$showLocation />
                        @endforeach
                    @else
                        @foreach ($notesCollection as $item)
                            <x-note-card :note="$item" :$search :active="$note === $item->id" :$folderPaths :$showLocation />
                        @endforeach
                    @endif
                </div>
            @endif
        @endif
    </div>

    {{-- Selection mode: what works with several notes --}}
    <div class="bulkbar" x-show="selected !== null" x-cloak>
        @if ($isTrash)
            @can('write')
                <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulk('restore')">
                    <x-icon name="restore" /><span>{{ __('Zurückholen') }}</span>
                </button>
                <button type="button" class="bulkbar__action bulkbar__action--danger" x-bind:disabled="!selected?.length" x-on:click="bulkDestroy()">
                    <x-icon name="trash" /><span>{{ __('Löschen') }}</span>
                </button>
            @endcan
        @else
            @can('write')
                <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulkMove($event.currentTarget)">
                    <x-icon name="move" /><span>{{ __('Verschieben') }}</span>
                </button>
                <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulkLabel($event.currentTarget)">
                    <x-icon name="tag" /><span>{{ __('Label') }}</span>
                </button>
                <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulkPin()">
                    <x-icon name="pin" /><span x-text="allPinned() ? @js(__('Lösen')) : @js(__('Anheften'))">{{ __('Anheften') }}</span>
                </button>
            @endcan
            <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulkExport($event.currentTarget)">
                <x-icon name="download" /><span>{{ __('Sichern [Export]') }}</span>
            </button>
            <button type="button" class="bulkbar__action" x-bind:disabled="!selected?.length" x-on:click="bulkOffline()">
                <x-icon name="offline" /><span>{{ __('Offline') }}</span>
            </button>
            @can('write')
                <button type="button" class="bulkbar__action bulkbar__action--danger" x-bind:disabled="!selected?.length" x-on:click="bulk('trash')">
                    <x-icon name="trash" /><span>{{ __('Papierkorb') }}</span>
                </button>
            @endcan
        @endif
    </div>

    {{-- The floating plus – only on phones, where the buttons at the top are hard to reach. --}}
    <button type="button" class="plus-fab" title="{{ __('Neu …') }}" aria-label="{{ __('Neu') }}" aria-haspopup="menu"
            x-show="compact && meta.creatable && selected === null" x-cloak
            x-on:click="NotesApp.menus.plus($wire, $event.currentTarget, () => $refs.pdfInput.click())">
        <x-icon name="plus" />
    </button>
</div>
