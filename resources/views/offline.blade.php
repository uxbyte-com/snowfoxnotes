<!doctype html>
<html lang="{{ app()->getLocale() }}" {{ $htmlAttributes->only(['data-base', 'data-theme', 'data-role', 'data-brand-name', 'data-brand-accent', 'data-brand-logo']) }}>
<head>
    @include('layouts.head', ['title' => 'Snowfox Notes – offline'])
    @vite(['resources/css/app.css', 'resources/js/offline.ts'])
    @include('layouts.partials.brand-css')
</head>
<body>
{{--
    The offline view. The service worker delivers it when the server cannot be
    reached. It works only with what this device keeps: the notes someone made
    available offline (resources/js/components/offline-app.ts).
    <html> takes only base, theme and role from App\View\Composers\ClientBootstrap:
    offline there is no assistant and no text recognition.
--}}
<div id="root">
    <div class="app" x-data="offlineApp" x-cloak
         x-bind:data-drawer="compact && drawer ? 'open' : null">

        <div class="pane sidebar" x-bind:data-open="compact && drawer ? 'true' : null">
            <header class="brand">
                <span class="brand__icon app-icon" aria-hidden="true"></span>
                <span class="brand__text">
                    <h1 class="brand__name" x-text="brandName()">Snowfox Notes</h1>
                    <span class="brand__tagline">{{ __('Offline-Ansicht') }}</span>
                </span>
            </header>
            <div class="offline-banner" role="status">
                <x-icon name="cloudOff" />
                <span x-show="!online">{{ __('Ohne Verbindung. Du arbeitest mit den Notizen, die auf diesem Gerät bereitliegen.') }}</span>
                <span x-show="online">{{ __('Wieder verbunden.') }}</span>
            </div>
            <div class="pane__scroll sidebar__scroll">
                <button type="button" class="row" x-bind:class="{ 'row--active': folder === null }" x-on:click="chooseFolder(null)">
                    <x-icon name="offlineOn" class="row__icon" />
                    <span class="row__label">{{ __('Alle offline') }}</span>
                    <span class="row__count" x-text="notes.length || ''"></span>
                </button>
                <h2 class="sidebar__section-title" x-show="folders.length > 0">{{ __('Ordner') }}</h2>
                <template x-for="entry in folders" :key="entry.id">
                    <button type="button" class="row row--folder" x-bind:class="{ 'row--active': folder === entry.id }"
                            x-bind:style="`--depth: ${entry.depth}`"
                            x-on:click="chooseFolder(entry.id)">
                        <span class="disclosure disclosure--empty" aria-hidden="true"></span>
                        <span class="row__icon row__icon--folder" x-bind:class="{ 'row__icon--nested': entry.depth > 0 }" x-html="icon(entry.icon)" x-bind:style="`--folder-color: ${entry.color}`"></span>
                        <span class="row__label" x-text="entry.name"></span>
                        <span class="row__count" x-text="entry.count || ''"></span>
                    </button>
                </template>
            </div>
            <div class="sidebar__footer">
                <span class="sync-badge sync-badge--offline" x-show="pending > 0">
                    <span class="sync-badge__dot"></span>
                    <span x-text="pending === 1 ? @js(__('1 Änderung wartet')) : @js(__(':count Änderungen warten')).replace(':count', pending)"></span>
                </span>
                <button type="button" class="text-button" x-show="online" x-on:click="backOnline()">
                    <x-icon name="refresh" />
                    <span>{{ __('Zur vollen Ansicht') }}</span>
                </button>
            </div>
        </div>

        <div class="drawer-scrim" aria-hidden="true" x-on:click="drawer = false"></div>

        <div class="pane notelist" x-bind:data-hidden="paneState('list')">
            <header class="pane__header">
                <button type="button" class="icon-button icon-button--quiet drawer-button" aria-label="{{ __('Ordner öffnen') }}" x-on:click="drawer = true">
                    <x-icon name="burger" />
                </button>
                <h2 class="pane__title" x-text="folderName()"></h2>
                <div class="pane__spacer"></div>
                <button type="button" class="icon-button" title="{{ __('Neue Notiz') }}" aria-label="{{ __('Neue Notiz') }}" x-show="canWrite()" x-on:click="createNote()">
                    <x-icon name="newNote" />
                </button>
            </header>
            <div class="search">
                <div class="search__field">
                    <x-icon name="search" />
                    <input class="search__input" type="search" placeholder="{{ __('Titel, Inhalt, Label …') }}" x-model="search"
                           x-on:keydown.escape="search = ''">
                    <button type="button" class="icon-button icon-button--quiet icon-button--tiny" aria-label="{{ __('Suche löschen') }}"
                            x-show="search" x-cloak x-on:click="search = ''">
                        <x-icon name="close" />
                    </button>
                </div>
            </div>
            <div class="pane__scroll">
                <template x-if="visible().length === 0">
                    <div class="empty-state">
                        <x-icon name="offline" class="empty-state__icon" />
                        <p class="empty-state__title" x-text="notes.length === 0 ? @js(__('Nichts offline verfügbar')) : @js(__('Keine Treffer'))"></p>
                        <p class="empty-state__text" x-text="notes.length === 0 ? @js(__('Mit Verbindung lassen sich Notizen und Ordner über ihr Menü offline verfügbar machen.')) : @js(__('Andere Suchbegriffe versuchen.'))"></p>
                    </div>
                </template>
                <div class="notelist__items">
                    <template x-for="note in visible()" :key="note.id">
                        <button type="button" class="note-card" x-bind:class="{ 'note-card--active': current && current.id === note.id }" x-on:click="open(note.id)">
                            <span class="note-card__head">
                                <span class="note-card__title">
                                    <span x-show="note.pdf" x-html="icon('pdf')"></span>
                                    <span class="note-card__title-text" x-text="displayTitle(note)"></span>
                                    <span class="note-card__offline" x-show="queued.includes(note.id)" title="{{ __('Offline geändert') }}" x-html="icon('clock')"></span>
                                </span>
                                <span class="note-card__date" x-text="date(note.updatedAt)"></span>
                            </span>
                            <span class="note-card__preview" x-text="preview(note)"></span>
                            <span class="note-card__footer" x-show="folder === null || note.tags.length">
                                <span class="note-card__location" x-show="folder === null">
                                    <span x-html="icon('folder')"></span>
                                    <span x-text="note.folderPath || @js(__('Oberste Ebene'))"></span>
                                </span>
                                <template x-for="tag in note.tags" :key="tag">
                                    <span class="note-card__tag" x-text="'#' + tag"></span>
                                </template>
                            </span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        <div class="pane editor" x-bind:data-hidden="paneState('editor')">
            <header class="pane__header">
                <button type="button" class="back-button" x-on:click="pane = 'list'">
                    <x-icon name="chevronLeft" />
                    <span>{{ __('Notizen') }}</span>
                </button>
                <span class="note-card__location note-card__location--flush" x-text="current ? (current.folderPath || @js(__('Oberste Ebene'))) : ''"></span>
                <div class="pane__spacer"></div>
            </header>
            <template x-if="!current">
                <div class="empty-state">
                    <x-icon name="note" class="empty-state__icon" />
                    <p class="empty-state__title">{{ __('Keine Notiz ausgewählt') }}</p>
                    <p class="empty-state__text">{{ __('Wähle links eine Notiz aus oder lege eine neue an.') }}</p>
                </div>
            </template>
            <div class="editor__body" x-show="current && !current.pdf">
                <div x-ref="bars" class="editor__bars-host"></div>
                <div class="editor__scroll" x-ref="scroller">
                    <div class="editor__inner">
                        <div class="editor__banner" role="status" x-show="banner">
                            <x-icon name="info" />
                            <span x-text="banner"></span>
                        </div>
                        <input class="editor__title" placeholder="{{ __('Titel') }}" x-ref="title" x-bind:readonly="!canWrite()" x-on:input="titleChanged($event.target.value)">
                        <div class="editor__meta">
                            <span class="editor__meta-item" x-text="current ? @js(__('Angelegt von :name')).replace(':name', () => current.author || @js(__('Unbekannt'))) : ''"></span>
                            <span class="editor__meta-item" x-text="words === 1 ? @js(__('1 Wort')) : @js(__(':count Wörter')).replace(':count', words)"></span>
                            <span class="editor__meta-item" x-show="current && queued.includes(current.id)">{{ __('Offline geändert – wird abgeglichen') }}</span>
                        </div>
                        <div class="editor__tags" x-show="current && current.tags.length">
                            <template x-for="tag in (current ? current.tags : [])" :key="tag">
                                <span class="tag-chip" x-text="'#' + tag"></span>
                            </template>
                        </div>
                        <div x-ref="content" class="editor__content"></div>
                    </div>
                </div>
            </div>
            <div class="pdf-host" x-ref="pdf" x-show="current && current.pdf"></div>
        </div>
    </div>
</div>
</body>
</html>
