{{--
    The template gallery (App\Livewire\TemplateGallery) across list and editor column: own templates, the ones that
    ship with the app, the marketplace. Each tile shows what a note from it looks like; a click opens it large.
--}}
<div class="pane template-gallery">
    <header class="pane__header template-gallery__header">
        <button type="button" class="icon-button icon-button--quiet drawer-button" title="{{ __('Ordner') }}" aria-label="{{ __('Ordner öffnen') }}"
                x-bind:aria-expanded="drawer" x-on:click="drawer = true">
            <x-icon name="burger" />
        </button>
        <h2 class="pane__title">{{ __('Vorlagen') }}</h2>
    </header>

    <div class="pane__scroll">
        <div class="template-gallery__inner">
            <div class="template-gallery__intro">
                <h1 class="template-gallery__title">{{ __('Vorlagen') }}</h1>
                <p class="template-gallery__lead">{{ __('Für alles, was du immer wieder gleich anlegst – Tagebuch, Protokolle, ganze Projektordner. Platzhalter wie :example füllen sich beim Anlegen.', ['example' => \App\Support\Text\Placeholders::token('datum')]) }}</p>
            </div>

            <div class="template-gallery__tabs">
                <x-segmented :label="__('Bereich')">
                    <x-segmented.option :checked="$tab === 'mine'" wire:click="showTab('mine')">
                        {{ __('Meine Vorlagen') }} <span class="template-gallery__count">{{ $counts['mine'] }}</span>
                    </x-segmented.option>
                    <x-segmented.option :checked="$tab === 'available'" wire:click="showTab('available')">
                        {{ __('Verfügbar') }} <span class="template-gallery__count">{{ $counts['available'] }}</span>
                    </x-segmented.option>
                    @if ($catalogHost !== null)
                        <x-segmented.option :checked="$tab === 'market'" wire:click="showTab('market')">{{ __('Marktplatz') }}</x-segmented.option>
                    @endif
                </x-segmented>
            </div>

            @if ($tab !== 'market' || $catalogOpen)
                <div class="template-gallery__filters">
                    <div class="search__field template-gallery__search">
                        <x-icon name="search" />
                        <input class="search__input" type="search" placeholder="{{ __('Vorlagen durchsuchen …') }}" wire:model.live.debounce.250ms="search"
                               aria-label="{{ __('Vorlagen durchsuchen') }}">
                    </div>
                    @if ($categories->count() > 1)
                        <div class="template-gallery__chips" role="group" aria-label="{{ __('Kategorie') }}">
                            <button type="button" @class(['chip', 'chip--on' => $category === '']) aria-pressed="{{ $category === '' ? 'true' : 'false' }}"
                                    wire:click="$set('category', '')">{{ __('Alle') }}</button>
                            @foreach ($categories as $name)
                                <button type="button" @class(['chip', 'chip--on' => $category === $name]) aria-pressed="{{ $category === $name ? 'true' : 'false' }}"
                                        x-on:click="$wire.set('category', @js($name))" wire:key="chip-{{ md5($name) }}">{{ $name }}</button>
                            @endforeach
                        </div>
                    @endif
                    @if ($tab === 'available' && ! $allBuiltInAdded)
                        <button type="button" class="button template-gallery__all" wire:click="addBuiltIn">{{ __('Alle hinzufügen') }}</button>
                    @endif
                </div>
            @endif

            {{-- Brought into view when it appears: a package is read in at the foot of the page. --}}
            @if ($message || $problem)
                <div class="template-gallery__outcome" wire:key="outcome-{{ md5($message.'|'.$problem) }}" x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' })">
                    @include('livewire.settings.partials.outcome')
                </div>
            @endif

            @if ($tab === 'market' && ! $catalogOpen)
                <div class="template-gallery__market-intro">
                    <x-icon name="sparkles" class="template-gallery__market-icon" />
                    <h3>{{ __('Mehr Vorlagen im Marktplatz') }}</h3>
                    <p>{{ __('Fertige Pakete für Journaling, Arbeit, Studium und mehr – kostenlose fügst du direkt hinzu, andere kaufst du im Shop und liest die Datei hier ein.') }}</p>
                    <p class="template-gallery__privacy">{{ __('Erst jetzt fragt Snowfox bei :host nach, was es gibt – vorher nie.', ['host' => $catalogHost]) }}</p>
                    <button type="button" class="button button--primary" wire:click="openCatalog">{{ __('Marktplatz öffnen') }}</button>
                </div>
            @elseif ($tab === 'market' && $catalogProblem !== null)
                <x-empty-state icon="cloudOff" :title="__('Der Marktplatz ist nicht erreichbar')" :text="$catalogProblem" />
            @elseif ($tiles->isEmpty())
                @if (trim($search) !== '' || $category !== '')
                    <x-empty-state icon="search" :title="__('Keine Treffer')" :text="__('Andere Suchbegriffe versuchen.')" />
                @elseif ($tab === 'mine')
                    <x-empty-state icon="template" :title="__('Noch keine eigenen Vorlagen')"
                                   :text="__('Öffne eine Notiz und wähle ⋯ → Als Vorlage sichern – oder am Ordner in der Seitenleiste, für einen ganzen Ordner. Oder fang mit einer mitgelieferten an.')">
                        <button type="button" class="button" wire:click="showTab('available')">{{ __('Mitgelieferte ansehen') }}</button>
                    </x-empty-state>
                @else
                    <x-empty-state icon="template" :title="__('Im Moment gibt es hier nichts für diese Sprache.')" />
                @endif
            @else
                <div class="template-gallery__grid">
                    @foreach ($tiles as $tile)
                        {{-- The button's ::after covers the tile – the page inside is content, not part of the button. --}}
                        <article class="tile" wire:key="tile-{{ $tile['kind'] }}-{{ $tile['id'] }}">
                            <div class="tile__paper" aria-hidden="true" inert>
                                @if ($tile['image'] !== '')
                                    <img class="tile__image" src="{{ $tile['image'] }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                                @else
                                    @include('livewire.template-gallery.paper', ['preview' => $tile['preview'], 'thumb' => true])
                                @endif
                                @if ($tile['price'] !== '')
                                    <span class="tile__badge tile__badge--price">{{ $tile['price'] }}</span>
                                @elseif ($tile['badge'] !== null)
                                    <span @class(['tile__badge', 'tile__badge--newer' => $tile['newer']])><x-icon :name="$tile['newer'] ? 'sparkles' : 'check'" /> {{ $tile['badge'] }}</span>
                                @endif
                            </div>
                            <h3 class="tile__name">
                                <x-icon :name="$tile['structure'] ? 'folder' : 'template'" class="tile__kind" />
                                <button type="button" class="tile__open" wire:click="show('{{ $tile['kind'] }}', '{{ $tile['id'] }}')">{{ $tile['name'] }}</button>
                            </h3>
                            @if ($tile['description'] !== '')
                                <p class="tile__description">{{ $tile['description'] }}</p>
                            @endif
                            @if ($tile['category'] !== '')
                                <span class="tile__category">{{ $tile['category'] }}</span>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif

            {{-- Packages: below the own templates and the marketplace, where a bought file is read in. --}}
            @if ($tab !== 'available')
                <section class="template-gallery__packages" aria-labelledby="template-packages-title">
                    <x-icon name="download" class="template-gallery__packages-icon" />
                    <div class="template-gallery__packages-text">
                        @if ($tab === 'market')
                            <h3 id="template-packages-title">{{ __('Schon gekauft?') }}</h3>
                            <p>{{ __('Ein gekauftes Paket kommt als Datei – lies es hier ein, dann stehen seine Vorlagen unter „Meine Vorlagen“.') }}</p>
                        @else
                            <h3 id="template-packages-title">{{ __('Vorlagen als Datei') }}</h3>
                            <p>{{ __('Ein Paket aus dem Shop oder von anderen einlesen – oder eigene Vorlagen samt Bildern als Datei weitergeben, an Kolleginnen oder eine andere Instanz.') }}</p>
                        @endif
                        @error('package') <p class="settings__problem" role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div class="template-gallery__packages-actions">
                        <span wire:loading wire:target="package" class="template-gallery__busy">{{ __('Wird eingelesen …') }}</span>
                        <x-file-button accept=".zip,application/zip" wire:model="package">
                            <x-icon name="upload" /> {{ __('Paket einlesen') }}
                        </x-file-button>
                        @if ($tab === 'mine' && $templates->isNotEmpty())
                            <button type="button" class="button" wire:click="startExport" title="{{ __('Ausgewählte Vorlagen mit ihren Bildern und Anhängen in einer Datei.') }}">
                                <x-icon name="download" /> {{ __('Als Paket weitergeben') }}
                            </button>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>

    @if ($open !== null)
        @include('livewire.template-gallery.dialog')
    @endif
    @if ($exporting)
        @include('livewire.template-gallery.export')
    @endif
</div>
