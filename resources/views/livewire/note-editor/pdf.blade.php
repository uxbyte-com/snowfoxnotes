{{-- A PDF brings its own viewer. Title and labels stay; next to it the notes about it. --}}
<div class="pdf-view" x-data="pdfNotes" x-on:pdf-page-changed="current = $event.detail">
    <div class="editor__header">
        <div class="pdf-header">
            <input class="editor__title editor__title--small" wire:model.live.debounce.500ms="title"
                   placeholder="{{ $model->pdf?->name ?? 'PDF' }}" @readonly($locked)>
            @unless ($trashed)
                <button type="button" class="pill-button pdf-header__button" x-bind:class="{ 'pill-button--quiet': !open }"
                        x-bind:aria-pressed="String(open)" title="{{ __('Notizen zu diesem PDF') }}" x-on:click="toggle()">
                    <x-icon name="note" />
                    <span>{{ __('Notizen') }}</span>
                    @if ($pdfNotes->isNotEmpty())
                        <span class="pdf-notes__count">{{ $pdfNotes->count() }}</span>
                    @endif
                </button>
            @endunless
        </div>
        <x-tag-field :note="$model" :suggestions="$labelSuggestions" :$locked />
    </div>
    <div class="pdf-surface">
        <div class="pdf-host" wire:key="pdf-{{ $model->id }}" wire:ignore
             x-data="pdfViewer(@js([
                'noteId' => $model->id,
                'fileId' => $model->pdf_file_id,
                'url' => $model->pdf ? $model->pdf->url() : null,
                'name' => $model->pdf?->name ?? __('Dokument.pdf'),
                'pages' => (int) $model->pdf_pages,
                'editable' => ! $locked,
             ]))"></div>

        @unless ($trashed)
            @include('livewire.note-editor.pdf-notes')
        @endunless
    </div>
</div>
