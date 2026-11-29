{{-- A button that opens the file picker; the slot is its text, the attributes go to the hidden file input. --}}
<label class="button button--file">
    {{ $slot }}
    <input type="file" {{ $attributes->class('visually-hidden') }}>
</label>
