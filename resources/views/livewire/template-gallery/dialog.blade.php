{{--
    One template large: on the left the page as a note from it looks (each note of a structure to pick), on the
    right what it is for and what can be done with it – use, describe, change, delete; add one that ships; add or
    buy one from the marketplace. $open: see App\Livewire\TemplateGallery::opened().
--}}
@php
    $preview = $open['preview'];
    $notes = $preview['notes'];
@endphp
<div class="overlay overlay--dim" x-data="versionsDialog"
     x-on:keydown.escape.window="$wire.close()" x-on:click.self="$wire.close()">
    <div class="dialog dialog--wide template-dialog" role="dialog" aria-modal="true" aria-labelledby="template-dialog-title" tabindex="-1"
         x-data="{ shown: 0 }" wire:key="template-dialog-{{ $open['kind'] }}-{{ $open['id'] }}">
        <div class="template-dialog__preview">
            @if ($notes !== [])
                <div class="template-dialog__notes" role="tablist" aria-label="{{ __('Notizen der Vorlage') }}">
                    @foreach ($notes as $index => $note)
                        <button type="button" role="tab" class="template-dialog__note"
                                x-bind:aria-selected="String(shown === {{ $index }})" x-on:click="shown = {{ $index }}">
                            <x-icon name="note" />
                            <span>
                                {{ $note['title'] ?: __('Ohne Titel') }}
                                @if ($note['path'] !== '')
                                    <small>{{ $note['path'] }}</small>
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
                @foreach ($notes as $index => $note)
                    <div class="template-dialog__page" x-show="shown === {{ $index }}" @if ($index > 0) x-cloak @endif>
                        @include('livewire.template-gallery.paper', ['preview' => ['title' => $note['title'], 'html' => $note['html'], 'folders' => [], 'notes' => []], 'thumb' => false])
                    </div>
                @endforeach
            @elseif (($open['image'] ?? '') !== '' && $preview['html'] === '')
                <img class="template-dialog__image" src="{{ $open['image'] }}" alt="" referrerpolicy="no-referrer">
            @else
                <div class="template-dialog__page">
                    @include('livewire.template-gallery.paper', ['preview' => $preview, 'thumb' => false])
                </div>
            @endif
        </div>

        <div class="template-dialog__side">
            <button type="button" class="icon-button icon-button--quiet template-dialog__close" title="{{ __('Schließen') }}" aria-label="{{ __('Schließen') }}" wire:click="close">
                <x-icon name="close" />
            </button>

            @if ($open['kind'] === 'template' && $editing === $open['id'])
                {{-- What the gallery says about it, and where its notes go. --}}
                <form class="template-dialog__form" wire:submit="save">
                    <h2 class="template-dialog__title" id="template-dialog-title">{{ __('Vorlage beschreiben') }}</h2>
                    <label class="field">
                        <span class="field__label">{{ __('Name') }}</span>
                        <input class="field__input" wire:model="name" maxlength="200" required aria-label="{{ __('Name der Vorlage') }}">
                    </label>
                    @error('name') <p class="settings__problem" role="alert">{{ $message }}</p> @enderror
                    <label class="field">
                        <span class="field__label">{{ __('Wofür') }}</span>
                        <textarea class="field__input templates__textarea" wire:model="description" rows="3" maxlength="500" aria-label="{{ __('Beschreibung der Vorlage') }}"></textarea>
                    </label>
                    <label class="field">
                        <span class="field__label">{{ __('Kategorie') }}</span>
                        <input class="field__input" wire:model="group" maxlength="60" list="template-categories" placeholder="{{ __('z. B. Journaling') }}" aria-label="{{ __('Kategorie') }}">
                        <datalist id="template-categories">
                            @foreach ($templates->pluck('category')->filter()->unique()->sort() as $name)
                                <option value="{{ $name }}"></option>
                            @endforeach
                        </datalist>
                    </label>
                    <label class="field">
                        <span class="field__label">{{ $open['structure'] ? __('Name des Ordners') : __('Ordner') }}</span>
                        <input class="field__input" wire:model="folder" maxlength="500" aria-label="{{ __('Ordner') }}">
                        <span class="field__hint">
                            {{ $open['structure']
                                ? __('So heißt der Ordner, der beim Anlegen entsteht – etwa „Sprint KW :example“.', ['example' => \App\Support\Text\Placeholders::token('kw')])
                                : __('Wohin neue Notizen kommen, Unterordner mit / – etwa „Journal/:example“. Fehlende Ordner werden angelegt. Leer: in den geöffneten Ordner.', ['example' => \App\Support\Text\Placeholders::token('jahr')]) }}
                        </span>
                    </label>
                    <div class="template-dialog__actions">
                        <button type="button" class="button" wire:click="cancel">{{ __('Abbrechen') }}</button>
                        <button type="submit" class="button button--primary">{{ __('Sichern') }}</button>
                    </div>
                </form>
            @else
                @if ($open['category'] !== '')
                    <span class="tile__category">{{ $open['category'] }}</span>
                @endif
                <h2 class="template-dialog__title" id="template-dialog-title">{{ $open['name'] }}</h2>
                @if ($open['description'] !== '')
                    <p class="template-dialog__description">{{ $open['description'] }}</p>
                @endif

                @include('livewire.settings.partials.outcome')

                <ul class="template-dialog__facts">
                    @if ($open['kind'] === 'offer')
                        @if ($open['author'] !== '')
                            <li><x-icon name="person" /> {{ __('Von :author', ['author' => $open['author']]) }}</li>
                        @endif
                        @if ($open['templates'] > 0)
                            <li><x-icon name="template" /> {{ \App\Support\Format::count($open['templates'], 'Vorlage', 'Vorlagen') }}</li>
                        @endif
                        <li><x-icon name="tag" /> {{ $open['price'] !== '' ? $open['price'] : __('Kostenlos') }}</li>
                    @elseif ($open['structure'])
                        <li><x-icon name="folder" /> {{ __('Legt den Ordner „:folder“ an, mit :notes.', ['folder' => \App\Support\Text\Placeholders::fill($open['folder'] ?: $open['name']), 'notes' => \App\Support\Format::count(count($notes), 'Notiz', 'Notizen')]) }}</li>
                    @elseif ($open['folder'] !== '')
                        <li><x-icon name="folder" /> {{ __('Neue Notizen kommen nach „:folder“.', ['folder' => \App\Support\Text\Placeholders::fill($open['folder'])]) }}</li>
                    @else
                        <li><x-icon name="folder" /> {{ __('Neue Notizen kommen in den geöffneten Ordner.') }}</li>
                    @endif
                    @if ($open['kind'] === 'template' && $open['package'] !== null)
                        <li><x-icon name="download" /> {{ $open['package'] === \App\Services\Notes\TemplatePackages::BUILT_IN ? __('Mitgeliefert') : __('Aus einem Paket') }}</li>
                    @endif
                </ul>

                @if ($open['kind'] === 'offer' && $open['contents'] !== [])
                    <h3 class="template-dialog__subtitle">{{ __('Enthalten') }}</h3>
                    <ul class="template-dialog__contents">
                        @foreach ($open['contents'] as $name)
                            <li><x-icon name="check" /> {{ $name }}</li>
                        @endforeach
                    </ul>
                @endif

                <div class="template-dialog__actions">
                    @if ($open['kind'] === 'template')
                        <button type="button" class="button button--primary" wire:click="useTemplate('{{ $open['id'] }}')">
                            <x-icon name="newNote" /> {{ $open['structure'] ? __('Ordner anlegen') : __('Notiz anlegen') }}
                        </button>
                        <button type="button" class="button" wire:click="edit('{{ $open['id'] }}')">{{ __('Beschreiben …') }}</button>
                        @unless ($open['structure'])
                            <button type="button" class="button" wire:click="editContent('{{ $open['id'] }}')">{{ __('Inhalt bearbeiten') }}</button>
                        @endunless
                        @if ($open['newer'] !== null)
                            <button type="button" class="button" wire:click="show('builtin', '{{ $open['newer'] }}')"><x-icon name="sparkles" /> {{ __('Neue Fassung ansehen') }}</button>
                        @endif
                        <button type="button" class="button button--danger-quiet" wire:click="delete('{{ $open['id'] }}')"
                                wire:confirm="{{ __('Die Vorlage „:name“ löschen? Notizen, die aus ihr entstanden sind, bleiben.', ['name' => $open['name']]) }}">{{ __('Löschen') }}</button>
                    @elseif ($open['kind'] === 'builtin')
                        @if ($open['installed'] !== null && $open['newer'])
                            <p class="template-dialog__hint">{{ __('Diese Vorlage gibt es jetzt in einer neuen Fassung. Deine hinzugefügte bleibt, bis du sie ersetzt.') }}</p>
                            <button type="button" class="button button--primary" wire:click="addBuiltIn('{{ $open['id'] }}')"
                                    wire:confirm="{{ __('„:name“ durch die neue Fassung ersetzen? Was du an der Vorlage selbst geändert hast, geht dabei verloren – Notizen aus ihr bleiben.', ['name' => $open['name']]) }}">
                                <x-icon name="sparkles" /> {{ __('Neue Fassung übernehmen') }}
                            </button>
                            <button type="button" class="button" wire:click="show('template', '{{ $open['installed']->id }}')">{{ __('Meine ansehen') }}</button>
                        @elseif ($open['installed'] !== null)
                            <button type="button" class="button button--primary" wire:click="useTemplate('{{ $open['installed']->id }}')">
                                <x-icon name="newNote" /> {{ $open['structure'] ? __('Ordner anlegen') : __('Notiz anlegen') }}
                            </button>
                            <button type="button" class="button" wire:click="show('template', '{{ $open['installed']->id }}')">{{ __('Unter „Meine Vorlagen“ ansehen') }}</button>
                        @else
                            <button type="button" class="button button--primary" wire:click="addBuiltIn('{{ $open['id'] }}')">
                                <x-icon name="plus" /> {{ __('Zu meinen Vorlagen') }}
                            </button>
                        @endif
                    @elseif ($open['price'] === '' && $open['download'] !== '')
                        <button type="button" class="button button--primary" wire:click="addFromCatalog('{{ $open['id'] }}')" wire:loading.attr="disabled">
                            <x-icon name="plus" /> {{ $open['added'] ? __('Neu laden') : __('Zu meinen Vorlagen') }}
                        </button>
                    @elseif ($open['url'] !== '')
                        <a class="button button--primary" href="{{ $open['url'] }}" target="_blank" rel="noopener noreferrer">
                            <x-icon name="link" /> {{ __('Im Shop kaufen – :price', ['price' => $open['price']]) }}
                        </a>
                        <p class="template-dialog__hint">{{ __('Nach dem Kauf bekommst du eine Datei – lies sie unten im Marktplatz mit „Paket einlesen“ ein.') }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
