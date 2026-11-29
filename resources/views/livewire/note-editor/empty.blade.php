<header class="pane__header">
    <button type="button" class="back-button" x-on:click="showPane('list')">
        <x-icon name="chevronLeft" />
        <span>{{ __('Notizen') }}</span>
    </button>
</header>
<x-empty-state icon="note" :title="__('Keine Notiz ausgewählt')" :text="__('Wähle links eine Notiz aus oder lege eine neue an.')" />
