{{--
    All images and attachments at a glance – and the way back to the note.
    Files nothing points to any more can be cleared away one by one.
--}}
@php
    $images = $files->filter(fn ($entry) => $entry['file']->isImage());
    $attachments = $files->reject(fn ($entry) => $entry['file']->isImage());
@endphp
@if ($files->isEmpty())
    <x-empty-state icon="image" :title="__('Noch keine Dateien')" :text="__('Bilder und Anhänge aus deinen Notizen sammeln sich hier – eingefügt werden sie im Editor.')" />
@else
    <div class="gallery">
        @foreach ($images as $entry)
            @php($file = $entry['file'])
            <figure class="gallery__item" wire:key="img-{{ $file->id }}">
                <button type="button" class="gallery__thumb" title="{{ __('Bild groß ansehen') }}"
                        x-on:click="NotesApp.viewImage(@js($file->url()), '', @js($entry['owner']?->id))">
                    <img src="{{ $file->url() }}" alt="" loading="lazy">
                </button>
                <x-media-origin :$file :owner="$entry['owner']" :kept="$entry['kept']" />
            </figure>
        @endforeach

        @if ($attachments->isNotEmpty())
            <div class="gallery__files">
                <h3 class="notelist__group-title">{{ __('Anhänge') }}</h3>
                @foreach ($attachments as $entry)
                    @php($file = $entry['file'])
                    <figure class="gallery__file" wire:key="file-{{ $file->id }}">
                        <a class="gallery__open" href="{{ $file->url() }}" target="_blank" rel="noopener" title="{{ __('„:name“ öffnen', ['name' => $file->name]) }}">
                            <x-icon name="attach" />
                            <span class="gallery__filename">{{ $file->name }}</span>
                            <span class="gallery__size">{{ \App\Support\Format::bytes($file->size) }}</span>
                        </a>
                        <x-media-origin :$file :owner="$entry['owner']" :kept="$entry['kept']" />
                    </figure>
                @endforeach
            </div>
        @endif
    </div>
@endif
