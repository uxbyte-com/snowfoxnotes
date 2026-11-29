{{-- One choice of an x-segmented control; the action comes as wire:click on it. --}}
@props(['checked' => false])
<button type="button" role="radio" aria-checked="{{ $checked ? 'true' : 'false' }}" {{ $attributes->class(['segmented__option', 'segmented__option--on' => $checked]) }}>{{ $slot }}</button>
