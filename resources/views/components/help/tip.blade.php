{{-- A highlighted hint in the help: `tip` (default), `note` or `warning`. --}}
@props(['kind' => 'tip'])
@php($label = ['tip' => __('Tipp'), 'note' => __('Gut zu wissen'), 'warning' => __('Achtung')][$kind] ?? __('Tipp'))
<aside @class(['help-tip', 'help-tip--'.$kind])>
    <x-icon :name="$kind === 'warning' ? 'info' : 'sparkles'" class="help-tip__icon" />
    <div>
        <strong class="help-tip__label">{{ $label }}</strong>
        {{ $slot }}
    </div>
</aside>
