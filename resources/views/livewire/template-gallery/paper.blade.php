{{--
    A template as a page (App\Services\Notes\TemplatePreview): small on a tile, large in the dialog. A structure
    shows its folders and notes on the tile; the dialog shows each of its notes.
    $preview: {title, html, folders, notes}; $thumb: the small one.
--}}
<div @class(['paper', 'paper--thumb' => $thumb])>
    @if ($preview['notes'] !== [] && $thumb)
        <div class="paper__tree">
            @foreach (array_slice($preview['folders'], 0, 4) as $folder)
                <div class="paper__tree-row" style="--depth: {{ $folder['depth'] }}"><x-icon name="folder" /> {{ $folder['name'] }}</div>
            @endforeach
            @foreach (array_slice($preview['notes'], 0, 6) as $note)
                <div class="paper__tree-row paper__tree-row--note"><x-icon name="note" /> {{ $note['title'] ?: __('Ohne Titel') }}</div>
            @endforeach
        </div>
    @else
        @if ($preview['title'] !== '')
            <div class="paper__title">{{ $preview['title'] }}</div>
        @endif
        @if ($preview['html'] !== '')
            <div class="paper__body">{!! $preview['html'] !!}</div>
        @elseif ($preview['title'] === '')
            <div class="paper__empty"><x-icon name="template" /></div>
        @endif
    @endif
</div>
