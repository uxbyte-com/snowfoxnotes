{{--
    A folder in the sidebar tree, with its expanded subfolders below.
    `children` maps parent id => folders ('' = top level), `rights` folder id => what the
    account may do with it and who else sees it (App\Livewire\Sidebar::folderRights).
--}}
@props(['folder', 'children', 'expanded', 'selection', 'renaming', 'counts', 'rights', 'depth' => 0, 'ancestors' => []])
@php
    $subfolders = $children->get($folder->id, collect());
    $isExpanded = in_array($folder->id, $expanded, true);
    $folderView = \App\Support\Selection::folder($folder->id)->key();
    $own = $rights[$folder->id];
    $menu = [
        'id' => $folder->id,
        'name' => $folder->name,
        'parentId' => $folder->parent_id,
        'icon' => $folder->iconName(),
        'color' => $folder->color,
        'topLevel' => $folder->parent_id === null,
        'writable' => $own['writable'],
        'canShare' => $own['canShare'],
    ];
@endphp
<div wire:key="folder-{{ $folder->id }}">
    <div @class(['row', 'row--folder', 'row--active' => $selection->is(\App\Enums\SelectionKind::Folder, $folder->id)])
         style="--depth: {{ $depth }}"
         role="button" tabindex="0"
         data-dnd-zone="{{ \App\Support\DropZone::folder($folder->id)->zone }}"
         data-ancestors="{{ implode(' ', $ancestors) }}"
         data-expandable="{{ $subfolders->isNotEmpty() && ! $isExpanded ? 'true' : 'false' }}"
         data-drag="{{ json_encode(['kind' => \App\Enums\DragKind::Folder->value, 'id' => $folder->id, 'label' => $folder->name, 'color' => $folder->colorValue(), 'parent' => $folder->parent_id]) }}"
         x-on:dnd-expand="$wire.expand(@js($folder->id))"
         x-on:click="NotesApp.select(@js($folderView))"
         x-on:keydown.enter.prevent="NotesApp.select(@js($folderView))"
         x-on:keydown.space.prevent="NotesApp.select(@js($folderView))"
         x-on:contextmenu.prevent="NotesApp.menus.folder($wire, $event, @js($menu))">
        <x-icon :name="$folder->iconName()" @class(['row__icon', 'row__icon--folder', 'row__icon--nested' => $depth > 0])
                style="--folder-color: {{ $folder->colorValue() }}" />
        @if ($renaming === $folder->id)
            <input class="rename-input" value="{{ $folder->name }}" maxlength="200"
                   x-data="renameInput(@js($folder->id))" x-on:click.stop x-on:keydown.stop
                   x-on:keydown.enter.prevent="submit()" x-on:keydown.escape.prevent="cancel()" x-on:blur="blur()">
        @else
            <span class="row__label">{{ $folder->name }}</span>
            @if ($own['sharing'])
                <span class="row__sharing" title="{{ $own['sharing']['hint'] }}">
                    <x-icon :name="$own['sharing']['icon']" />
                    <span class="visually-hidden">{{ $own['sharing']['hint'] }}</span>
                </span>
            @endif
            @if ($subfolders->isNotEmpty())
                <button type="button" @class(['disclosure', 'disclosure--open' => $isExpanded]) data-dnd-ignore
                        aria-label="{{ $isExpanded ? __('Unterordner ausblenden') : __('Unterordner einblenden') }}"
                        aria-expanded="{{ $isExpanded ? 'true' : 'false' }}"
                        wire:click.stop="toggle('{{ $folder->id }}')">
                    <x-icon name="chevronRight" />
                </button>
            @endif
            <span class="row__fill"></span>
            <x-icon name="offlineOn" class="row__offline" x-show="$store.offline.has('folder', {{ Js::from($folder->id) }})" x-cloak />
            <span class="row__count">{{ ($counts[$folder->id] ?? 0) ?: '' }}</span>
            <button type="button" class="row__more" data-dnd-ignore aria-label="{{ __('Optionen für :name', ['name' => $folder->name]) }}"
                    x-on:click.stop="NotesApp.menus.folder($wire, $event.currentTarget, @js($menu))">
                <x-icon name="ellipsis" />
            </button>
        @endif
    </div>
    @if ($isExpanded)
        @foreach ($subfolders as $child)
            <x-sidebar.folder-row :folder="$child" :children="$children" :expanded="$expanded" :selection="$selection"
                                  :renaming="$renaming" :counts="$counts" :rights="$rights" :depth="$depth + 1" :ancestors="[...$ancestors, $folder->id]" />
        @endforeach
    @endif
</div>
