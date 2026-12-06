{{-- Keywords the AI picked out of the note (App\Services\Notes\Keywords) – a click searches all notes for one, the X takes it away for good. Marked as AI work (AI Act, Art. 50). --}}
@props(['keywords', 'locked' => false])
@if ($keywords !== [])
    <div class="editor__keywords" role="group" aria-label="{{ __('Automatisch erkannte Schlagwörter') }}" title="{{ __('Automatisch erkannte Schlagwörter') }}">
        <x-icon name="sparkles" class="tag-field__icon" />
        @foreach ($keywords as $keyword)
            <span class="keyword-chip" wire:key="kw-{{ $loop->index }}-{{ $keyword }}">
                <button type="button" class="keyword-chip__search" wire:click="searchKeyword(@js($keyword))"
                        aria-label="{{ __('Nach „:name“ suchen', ['name' => $keyword]) }}">{{ $keyword }}</button>
                @unless ($locked)
                    <button type="button" class="tag-chip__remove" wire:click="removeKeyword(@js($keyword))"
                            aria-label="{{ __('Schlagwort :name entfernen', ['name' => $keyword]) }}">
                        <x-icon name="close" />
                    </button>
                @endunless
            </span>
        @endforeach
    </div>
@endif
