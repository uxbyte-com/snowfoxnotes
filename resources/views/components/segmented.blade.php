{{-- A segmented control (ARIA radio group); the arrow keys move the choice (resources/js/components/segmented.ts). --}}
@props(['label'])
<div {{ $attributes->class('segmented') }} role="radiogroup" aria-label="{{ $label }}" x-data="segmented" x-on:keydown="keydown($event)">
    {{ $slot }}
</div>
