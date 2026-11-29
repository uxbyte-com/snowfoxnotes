{{--
    A collection row at the top of the sidebar. No room for a disclosure arrow: it belongs to no tree.
    `badge`: the count as a red dot that asks to be looked at – for what is new to the person.
    `row`: its name in the account's sidebarHidden (App\Support\AccountPreferences::SIDEBAR_ROWS) – hideable rows only.
--}}
@props(['icon', 'label', 'count' => 0, 'badge' => false, 'view', 'active' => false, 'zone' => null, 'row' => null])
<button type="button"
        @class(['row', 'row--active' => $active])
        @if ($row !== null) data-row="{{ $row }}" @endif
        @if ($zone !== null) data-dnd-zone="{{ $zone }}" data-dnd-edges="into" @endif
        x-on:click="NotesApp.select('{{ $view }}')">
    <x-icon :name="$icon" class="row__icon" />
    <span class="row__label">{{ $label }}</span>
    @if ($badge && $count > 0)
        <span class="row__count row__count--badge">{{ $count > 99 ? '99+' : $count }}</span>
    @else
        <span class="row__count">{{ $count ?: '' }}</span>
    @endif
</button>
