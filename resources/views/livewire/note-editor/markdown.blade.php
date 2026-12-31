<div class="editor__body" wire:key="ed-{{ $model->id }}-{{ $stamp }}" x-data="noteEditor" data-payload="{{ json_encode($payload) }}" x-on:keydown.window="keys($event)">
    <div wire:ignore x-ref="bars" class="editor__bars-host"></div>

    <div class="editor__scroll" x-ref="scroller">
        <div class="editor__inner">
            <div class="editor__banner" role="status" x-show="banner" x-cloak>
                <x-icon name="info" />
                <span x-text="banner"></span>
                <span class="editor__banner-actions">
                    <button type="button" class="pill-button pill-button--quiet" x-on:click="banner = null">{{ __('Verstanden') }}</button>
                </span>
            </div>

            @if ($templateDraft !== null && ! $locked)
                {{-- The content of a template, being edited (App\Services\Notes\Templates::edit). --}}
                <div class="editor__banner">
                    <x-icon name="template" />
                    <span>{{ __('Du bearbeitest die Vorlage „:name“. Platzhalter wie :example bleiben stehen.', ['name' => $templateDraft->name, 'example' => \App\Support\Text\Placeholders::token('datum')]) }}</span>
                    <span class="editor__banner-actions">
                        <button type="button" class="pill-button" x-on:click="saveThen('discardTemplateDraft')">{{ __('Verwerfen') }}</button>
                        <button type="button" class="pill-button pill-button--primary" x-on:click="saveThen('applyTemplateDraft')">{{ __('In Vorlage übernehmen') }}</button>
                    </span>
                </div>
            @endif

            @if ($trashed)
                <div class="editor__banner">
                    <x-icon name="trash" />
                    <span>{{ __('Diese Notiz liegt im Papierkorb.') }}</span>
                    <span class="editor__banner-actions">
                        @can('write')
                        <button type="button" class="pill-button" wire:click="restore">{{ __('Wiederherstellen') }}</button>
                        <button type="button" class="pill-button pill-button--danger"
                                wire:click="destroy" wire:confirm="{{ __('Diese Notiz endgültig löschen?') }}">{{ __('Endgültig löschen') }}</button>
                        @endcan
                    </span>
                </div>
            @endif

            <input class="editor__title" wire:model.live.debounce.500ms="title" placeholder="{{ __('Titel') }}" @readonly($locked)
                   x-on:keydown.enter.prevent="focusStart()" x-on:keydown.down.prevent="focusStart()">

            <div class="editor__meta">
                @include('livewire.note-editor.date')
                <span class="editor__meta-item">
                    <x-icon name="person" />
                    {{ __('Angelegt von :name', ['name' => $model->author ?: __('Unbekannt')]) }}
                </span>
                @if ($model->edited_by && $model->edited_by !== $model->author)
                    <span class="editor__meta-item">
                        <x-icon name="note" />
                        {{ __('Zuletzt bearbeitet von :name', ['name' => $model->edited_by]) }}
                    </span>
                @endif
                <span class="editor__meta-item">
                    <x-icon name="clock" />
                    {{ __('Erstellt :date', ['date' => \App\Support\Format::fullDate($model->created_at)]) }}
                </span>
                <span class="editor__meta-item">{{ __('Geändert :date', ['date' => \App\Support\Format::fullDate($model->updated_at)]) }}</span>
                @if ($model->ai_text_at)
                    {{-- Text by the AI-Assistant stays recognizable (AI Act, Art. 50) – also in exports and backups. --}}
                    <span class="editor__meta-item" title="{{ __('Seit :date', ['date' => \App\Support\Format::fullDate($model->ai_text_at)]) }}">
                        <x-icon name="sparkles" />
                        {{ __('Enthält Text vom AI-Assistant') }}
                    </span>
                @endif
                <span class="editor__meta-item" x-text="words === 1 ? @js(__('1 Wort')) : @js(__(':count Wörter')).replace(':count', words)"></span>
                <span class="editor__meta-item" x-show="$store.offline.covers(@js($model->id), @js($model->folder_id))" x-cloak>
                    <x-icon name="offlineOn" /> {{ __('Offline verfügbar') }}
                </span>
            </div>

            <x-tag-field :note="$model" :suggestions="$labelSuggestions" :$locked />
            <x-keyword-list :$keywords :$locked />

            <div wire:ignore x-ref="content" class="editor__content"
                 data-people="{{ json_encode($people) }}"></div>

            @include('livewire.note-editor.backlinks')
        </div>
    </div>
</div>
