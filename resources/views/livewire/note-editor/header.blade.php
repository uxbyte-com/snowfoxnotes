<header class="pane__header">
    <button type="button" class="back-button" x-on:click="showPane('list')">
        <x-icon name="chevronLeft" />
        <span>{{ __('Notizen') }}</span>
    </button>
    <span class="note-card__location note-card__location--flush">
        <x-icon :name="count($path) ? end($path)->iconName() : 'folder'" class="editor__path-icon"
                :style="count($path) ? '--folder-color: '.$path[0]->colorValue() : null" />
        {{ count($path) ? collect($path)->pluck('name')->join(' › ') : __('Oberste Ebene') }}
    </span>
    <div class="pane__spacer"></div>
    <button type="button" class="icon-button" x-show="!compact"
            x-bind:class="{ 'icon-button--quiet': !focus }"
            x-bind:title="focus ? @js(__('Fokus verlassen (⌘⇧F)')) : @js(__('Nur den Text zeigen (⌘⇧F)'))"
            x-bind:aria-pressed="String(focus)" aria-label="{{ __('Fokus') }}"
            x-on:click="focus = !focus">
        <x-icon name="focus" x-show="!focus" />
        <x-icon name="focusOff" x-show="focus" x-cloak />
    </button>
    @unless ($locked)
        <button type="button" @class(['icon-button', 'icon-button--quiet' => ! $model->pinned])
                title="{{ $model->pinned ? __('Nicht mehr anheften') : __('Anheften') }}"
                aria-label="{{ $model->pinned ? __('Nicht mehr anheften') : __('Anheften') }}"
                aria-pressed="{{ $model->pinned ? 'true' : 'false' }}" wire:click="togglePin">
            <x-icon name="pin" />
        </button>
    @endunless
    <button type="button" class="icon-button icon-button--quiet" title="{{ __('Weitere Optionen') }}" aria-label="{{ __('Weitere Optionen') }}"
            x-on:click="NotesApp.menus.editor($wire, $event.currentTarget, @js($menuInfo))">
        <x-icon name="ellipsis" />
    </button>
</header>
