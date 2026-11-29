<button type="button" wire:key="note-{{ $note->id }}"
        @class(['note-card', 'note-card--active' => $active])
        x-bind:class="{ 'note-card--choosing': selected !== null }"
        x-bind:aria-pressed="selected !== null ? String(selected.includes(@js($note->id))) : null"
        data-note-id="{{ $note->id }}"
        data-drag="{{ json_encode($dragData()) }}"
        x-on:click="cardClick(@js($note->id))"
        x-on:contextmenu.prevent="cardMenu($event, @js($menu()))">
    <span class="note-card__choice" x-show="selected !== null" x-cloak
          x-bind:class="{ 'note-card__choice--on': selected?.includes(@js($note->id)) }" aria-hidden="true">
        <x-icon name="check" x-show="selected?.includes({{ Js::from($note->id) }})" />
    </span>
    <span class="note-card__head">
        <span class="note-card__title">
            @if ($note->pinned)
                <x-icon name="pin" class="icon--xs" />
            @endif
            @if ($note->isPdf())
                <x-icon name="pdf" class="icon--sm" />
            @endif
            <x-icon name="offlineOn" class="note-card__offline icon--sm"
                    x-show="!$store.offline.everything && $store.offline.covers({{ Js::from($note->id) }}, {{ Js::from($note->folder_id) }})" x-cloak />
            <span class="note-card__title-text">{!! \App\Support\Text\Highlight::html($note->displayTitle(), $term) !!}</span>
        </span>
        <span class="note-card__date">{{ \App\Support\Format::listDate($note->deleted_at ?? $note->updated_at) }}</span>
    </span>
    <span class="note-card__preview">
        @if ($pdfHit)
            <span class="note-card__page">{{ __('S. :page', ['page' => $pdfHit['page']]) }}</span> {!! \App\Support\Text\Highlight::snippet($pdfHit['excerpt'], $term) !!}
        @elseif ($note->isPdf())
            {{ \App\Support\Format::count((int) $note->pdf_pages, 'Seite', 'Seiten') }}@if ($note->pdf) · {{ \App\Support\Format::bytes((int) $note->pdf->size) }}@endif
        @elseif ($plain !== '')
            {!! $term !== '' ? \App\Support\Text\Highlight::snippet($plain, $term) : e($plain) !!}
        @else
            {{ __('Keine weiteren Inhalte') }}
        @endif
    </span>
    @if ($showLocation || $note->labels->isNotEmpty() || $note->date !== null)
        <span class="note-card__footer">
            @if ($note->date !== null)
                <span class="note-card__day" title="{{ \App\Support\Day::long($note->date) }}">
                    <x-icon name="calendar" class="note-card__location-icon" />
                    {{ \App\Support\Day::short($note->date) }}
                </span>
            @endif
            @if ($showLocation)
                <span class="note-card__location">
                    <x-icon name="folder" class="note-card__location-icon" :style="$location() !== null ? '--folder-color: '.$location()['color'] : null" />
                    {{ $location()['label'] ?? __('Oberste Ebene') }}
                </span>
            @endif
            @foreach ($note->labels->pluck('name')->sort()->values() as $tag)
                <span class="note-card__tag">#{{ $tag }}</span>
            @endforeach
        </span>
    @endif
</button>
