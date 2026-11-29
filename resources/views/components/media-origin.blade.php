{{-- Below a file in the media library: the note that uses it, or a way to clear it away. --}}
@props(['file', 'owner', 'kept' => false])
<figcaption class="gallery__meta">
    @if ($owner)
        <button type="button" class="gallery__note" title="{{ __('Zu „:title“', ['title' => $owner->displayTitle()]) }}" wire:click="open('{{ $owner->id }}')">
            <x-icon name="note" />
            {{ $owner->displayTitle() }}
        </button>
    @elseif ($kept)
        {{-- Still needed by a version, a template or a note in the trash – bringing it back must find the file. --}}
        <span class="gallery__orphan" title="{{ __('Wird noch von einer früheren Version, einer Vorlage oder einer Notiz im Papierkorb gebraucht') }}">
            <x-icon name="info" />
            {{ __('Nur in Versionen, Vorlagen oder Papierkorb') }}
        </span>
    @else
        <span class="gallery__orphan">
            <x-icon name="info" />
            {{ __('Ohne Notiz') }}
        </span>
    @endif
    <span class="gallery__date">{{ \App\Support\Format::listDate($file->created_at) }}</span>
    @if (! $owner && ! $kept)
        @can('write')
            <button type="button" class="icon-button icon-button--danger gallery__remove" title="{{ __('Datei wegräumen') }}" aria-label="{{ __('Datei wegräumen') }}"
                    wire:click="removeFile('{{ $file->id }}')" wire:confirm="{{ __('Diese Datei endgültig wegräumen?') }}">
                <x-icon name="trash" />
            </button>
        @endcan
    @endif
</figcaption>
