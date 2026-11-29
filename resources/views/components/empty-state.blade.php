{{-- A centred hint where a list or panel has nothing to show; the slot takes extra actions. --}}
@props(['icon', 'title', 'text' => null])
<div {{ $attributes->class('empty-state') }}>
    <x-icon :name="$icon" class="empty-state__icon" />
    <p class="empty-state__title">{{ $title }}</p>
    @if ($text !== null)
        <p class="empty-state__text">{{ $text }}</p>
    @endif
    {{ $slot }}
</div>
