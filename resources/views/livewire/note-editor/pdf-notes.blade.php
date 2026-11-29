<aside class="pdf-notes" x-show="open" x-cloak aria-label="{{ __('Notizen zu diesem PDF') }}">
    <header class="pdf-notes__header">
        <h2 class="backlinks__title backlinks__title--flush">{{ __('Notizen zu diesem PDF') }}</h2>
        <button type="button" class="icon-button icon-button--quiet" title="{{ __('Schließen') }}" aria-label="{{ __('Notizen schließen') }}" x-on:click="toggle()">
            <x-icon name="close" />
        </button>
    </header>

    @can('write')
    <form class="pdf-notes__quick" x-on:submit.prevent="remark()">
        <textarea class="field__input" rows="3" x-ref="draft" x-model="draft" maxlength="5000"
                  x-bind:placeholder="@js(__('Gedanke zu Seite :page …')).replace(':page', page())"
                  x-on:keydown.meta.enter.prevent="remark()" x-on:keydown.ctrl.enter.prevent="remark()"></textarea>
        <div class="pdf-notes__buttons">
            <span class="pdf-notes__tip">{{ __('⌘↩ notiert') }}</span>
            <button type="submit" class="button button--primary" x-bind:disabled="!draft.trim() || sending">{{ __('Notieren') }}</button>
        </div>
    </form>
    <div class="pdf-notes__more">
        <button type="button" class="text-button" x-on:click="$wire.newPdfNote(page())"><x-icon name="newNote" /> {{ __('Neue Notiz dazu') }}</button>
        <button type="button" class="text-button" x-on:click="link()"><x-icon name="noteLink" /> {{ __('Verknüpfen …') }}</button>
    </div>
    @endcan

    @if ($pdfNotes->isEmpty())
        @can('write')
            <p class="pdf-notes__empty">{{ __('Noch keine Notizen. Was du hier notierst, sammelt sich in „Gedanken zu :title“.', ['title' => $model->displayTitle()]) }}</p>
        @else
            <p class="pdf-notes__empty">{{ __('Noch keine Notizen zu diesem PDF.') }}</p>
        @endcan
    @else
        <ul class="pdf-notes__list">
            @foreach ($pdfNotes as $related)
                <li class="pdf-notes__entry" wire:key="pn-{{ $related['id'] }}">
                    <button type="button" class="pdf-notes__title" x-on:click="Livewire.dispatch('open-note', { id: @js($related['id']) })">
                        <x-icon name="note" />
                        <span>{{ $related['title'] }}</span>
                    </button>
                    @if ($related['excerpt'] !== '')
                        <p class="pdf-notes__excerpt">{{ $related['excerpt'] }}</p>
                    @endif
                    @if ($related['pages'])
                        <div class="pdf-notes__pages">
                            @foreach ($related['pages'] as $page)
                                <button type="button" class="tag-chip pdf-notes__page" title="{{ __('Zu Seite :page', ['page' => $page]) }}" x-on:click="jump({{ $page }})">{{ __('S. :page', ['page' => $page]) }}</button>
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <p class="pdf-notes__status">
        @switch($pdfFile?->text_status)
            @case(\App\Enums\OcrStatus::Done)
                {{ __('Text erkannt – Suche und AI-Assistant kennen den Inhalt.') }}
                @break
            @case(\App\Enums\OcrStatus::Pending)
                {{ $ocrWaiting }}
                @break
            @case(\App\Enums\OcrStatus::Failed)
                {{ __('Texterkennung fehlgeschlagen: :error', ['error' => $pdfFile->text_error]) }}
                @break
        @endswitch
    </p>
</aside>
