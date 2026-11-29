{{-- The labels of a note, editable in place (resources/js/components/tag-field.ts). In the trash and for readers they stay as they are. --}}
@props(['note', 'suggestions', 'locked'])
@php($tags = $note->tags())
<div class="editor__tags" x-data="tagField" data-last-tag="{{ end($tags) ?: '' }}">
    <x-icon name="tag" class="tag-field__icon" />
    @foreach ($tags as $tag)
        <span class="tag-chip tag-chip--editable" wire:key="tag-{{ $tag }}">
            #{{ $tag }}
            @unless ($locked)
                <button type="button" class="tag-chip__remove" aria-label="{{ __('Label :name entfernen', ['name' => $tag]) }}" wire:click="removeTag(@js($tag))">
                    <x-icon name="close" />
                </button>
            @endunless
        </span>
    @endforeach
    @unless ($locked)
        <input class="tag-input" list="tag-suggestions-{{ $note->id }}" x-model="draft"
               placeholder="{{ count($tags) ? __('Weiteres …') : __('Label hinzufügen') }}"
               x-on:blur="commit()" x-on:keydown="keydown($event)">
        <datalist id="tag-suggestions-{{ $note->id }}">
            @foreach ($suggestions as $suggestion)
                <option value="{{ $suggestion }}"></option>
            @endforeach
        </datalist>
    @endunless
</div>
