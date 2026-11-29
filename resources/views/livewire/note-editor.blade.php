<div class="pane editor" wire:ignore.self x-bind:data-hidden="paneState('editor')">
    @if (! $model)
        @include('livewire.note-editor.empty')
    @else
        @include('livewire.note-editor.header')

        @if ($model->isPdf())
            @include('livewire.note-editor.pdf')
        @else
            @include('livewire.note-editor.markdown')
        @endif

        @if ($dialog === \App\Enums\EditorDialog::Versions->value)
            @include('livewire.note-editor.versions')
        @endif
    @endif
</div>
