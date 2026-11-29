{{--
    One API key in Settings → AI-Assistant or Texterkennung, as a section of its own: the key with
    its test button, the test result and "Schlüssel entfernen". The slot holds
    further rows (the model choice, the PDF text status).
--}}
@props([
    'label',
    'provider',
    'model',
    'test',
    'typed',
    'stored',
    'placeholder',
    'status',
    'hint',
    'forgetConfirm',
])
<x-settings.section :title="$label" :description="$hint" {{ $attributes }}>
    <x-settings.row :label="__('Schlüssel')" stacked>
        <x-slot:details>
            @if ($status)
                <span @class(['settings-row__hint', 'settings-row__hint--ok' => $status['kind'] === 'ok', 'settings-row__hint--danger' => $status['kind'] !== 'ok'])>{{ $status['text'] }}</span>
            @endif
        </x-slot:details>
        <div class="settings-row__fields settings-row__fields--inline">
            <input class="field__input" type="password" wire:model="{{ $model }}" aria-label="{{ __('Schlüssel für :provider', ['provider' => $provider->label()]) }}"
                   placeholder="{{ $stored ? __('•••••••• hinterlegt') : $placeholder }}" autocomplete="off" spellcheck="false">
            <button type="button" class="button" wire:click="{{ $test }}" wire:loading.attr="disabled" wire:target="{{ $test }}">
                <span wire:loading.remove wire:target="{{ $test }}">{{ $typed ? __('Sichern und testen') : __('Testen') }}</span>
                <span wire:loading wire:target="{{ $test }}">{{ __('Prüfe …') }}</span>
            </button>
            @if ($stored)
                <button type="button" class="button button--danger-quiet" wire:click="forgetKey('{{ $provider->value }}')" wire:confirm="{{ $forgetConfirm }}">{{ __('Entfernen') }}</button>
            @endif
        </div>
    </x-settings.row>
    {{ $slot }}
</x-settings.section>
