@if ($backlinks->isNotEmpty())
    <section class="backlinks">
        <h2 class="backlinks__title">
            {{ \App\Support\Format::count($backlinks->count(), 'Verweis auf diese Notiz', 'Verweise auf diese Notiz') }}
        </h2>
        <ul class="backlinks__list">
            @foreach ($backlinks as $link)
                <li wire:key="bl-{{ $link->id }}">
                    <button type="button" class="backlinks__item" x-on:click="Livewire.dispatch('open-note', { id: @js($link->id) })">
                        <x-icon name="note" />
                        <span>{{ trim($link->title) ?: __('Ohne Titel') }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </section>
@endif
