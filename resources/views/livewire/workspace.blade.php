<div class="app"
     x-data="workspace({ note: @js($note) })"
     x-bind:data-drawer="compact && drawer ? 'open' : null"
     x-bind:data-focus="!compact && focus ? 'on' : null"
     x-on:pane.window="showPane($event.detail.show)"
     x-on:drawer.window="drawer = $event.detail.open"
     x-on:keydown.window="shortcuts($event)">

    {{--
        Fixed keys: without them Livewire numbers the child components itself,
        and `wire:key` inside their templates shifts that numbering. On the next
        render it then took list, editor and assistant for new ones and rebuilt
        them – editor and PDF viewer included.
    --}}

    <livewire:sidebar :view="$view" wire:key="sidebar" />

    <div class="drawer-scrim" aria-hidden="true"
         x-on:pointerdown="scrimDown($event)"
         x-on:pointerup="scrimUp($event)"
         x-on:pointercancel="scrimPress = null"></div>

    {{-- The template gallery takes list and editor column together. --}}
    @if ($view === \App\Enums\SelectionKind::Templates->value)
        <livewire:template-gallery wire:key="template-gallery" />
    @else
        <livewire:note-list :view="$view" :note="$note" wire:key="note-list" />

        <livewire:note-editor :note="$note" wire:key="note-editor" />
    @endif

    <livewire:assistant wire:key="assistant" />
    <livewire:folder-sharing-dialog wire:key="folder-sharing" />
</div>
