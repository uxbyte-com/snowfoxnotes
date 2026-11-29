{{--
    The day the note belongs to – it then shows in the calendar on that day. The browser's own date picker lies
    invisibly over the chip: a tap opens it on phones, showPicker() on computers, where a click alone would only
    select a part of the date.
--}}
@if ($model->date !== null || ! $locked)
    <span @class(['date-chip', 'date-chip--empty' => $model->date === null])>
        <x-icon name="calendar" />
        <span>{{ $model->date !== null ? \App\Support\Day::long($model->date) : __('Datum') }}</span>
        @unless ($locked)
            <input type="date" class="date-chip__input" value="{{ $model->date }}"
                   aria-label="{{ $model->date !== null ? __('Datum ändern') : __('Datum festlegen') }}"
                   x-on:click="'showPicker' in $el && $el.showPicker()"
                   x-on:change="$wire.setDate($event.target.value)">
        @endunless
    </span>
    @if ($model->date !== null && ! $locked)
        <button type="button" class="icon-button icon-button--quiet icon-button--tiny" title="{{ __('Datum entfernen') }}"
                aria-label="{{ __('Datum entfernen') }}" wire:click="setDate('')">
            <x-icon name="close" />
        </button>
    @endif
@endif
