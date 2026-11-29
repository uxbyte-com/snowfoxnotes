{{--
    One setting inside an x-settings.section: name and explanation on the left,
    the control (the slot) on the right. `stacked` puts the control below – for
    wide ones such as the typeface choice; on phones every row stacks.
    The `details` slot goes under the explanation (live status lines, warnings).
    `as="label"` makes the whole row toggle its switch.
    `error` names the field whose validation message shows here.
--}}
@props(['label', 'hint' => null, 'stacked' => false, 'as' => 'div', 'error' => null])
<{{ $as }} {{ $attributes->class(['settings-row', 'settings-row--stacked' => $stacked]) }}>
    <div class="settings-row__text">
        <span class="settings-row__label">{{ $label }}</span>
        @if ($hint)
            <span class="settings-row__hint">{{ $hint }}</span>
        @endif
        {{ $details ?? '' }}
        @if ($error)
            @error($error) <span class="settings-row__hint settings-row__hint--danger" role="alert">{{ $message }}</span> @enderror
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="settings-row__control">{{ $slot }}</div>
    @endif
</{{ $as }}>
