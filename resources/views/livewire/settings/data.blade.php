@use('App\Support\Format')
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Bestand')" padded>
        <dl class="settings-stats">
            <div class="settings-stats__item"><dt>{{ __('Notizen') }}</dt><dd>{{ Format::number($counts['notes']) }}</dd></div>
            <div class="settings-stats__item"><dt>{{ __('Ordner') }}</dt><dd>{{ Format::number($counts['folders']) }}</dd></div>
            <div class="settings-stats__item"><dt>{{ __('Labels') }}</dt><dd>{{ Format::number($counts['labels']) }}</dd></div>
            <div class="settings-stats__item"><dt>{{ $storage['count'] === 1 ? __('Datei') : __('Dateien') }}</dt><dd>{{ Format::number($storage['count']) }} <small>{{ Format::bytes($storage['used']) }}</small></dd></div>
            @if ($storage['free'])
                <div class="settings-stats__item"><dt>{{ __('Noch frei') }}</dt><dd>{{ Format::bytes($storage['free']) }}</dd></div>
            @endif
        </dl>
    </x-settings.section>

    {{-- Period, history and cleaning up apply to everyone – an admin sets them. --}}
    @can('admin')
        <x-settings.section :title="__('Papierkorb')">
            <x-settings.row :label="__('Aufbewahrung')" :hint="__('So lange bleibt Gelöschtes liegen, dann ist es für alle Konten endgültig weg.')">
                <x-segmented :label="__('Aufbewahrung im Papierkorb')">
                    @foreach (\App\Enums\TrashPeriod::cases() as $period)
                        <x-segmented.option :checked="$trashPeriod === $period" wire:click="setTrashDays({{ $period->value }})">{{ $period->label() }}</x-segmented.option>
                    @endforeach
                </x-segmented>
            </x-settings.row>
        </x-settings.section>

        <x-settings.section :title="__('Versionen')">
            <x-settings.row :label="__('Gesicherte Stände')"
                            :hint="$versions === 0 ? __('Noch keine gesicherten Stände.') : __(':versions · rund :size', ['versions' => Format::count($versions, 'Stand', 'Stände'), 'size' => Format::bytes($versionBytes)])">
                <button type="button" class="button button--danger-quiet" @disabled($versions === 0) wire:click="clearAllVersions"
                        wire:confirm="{{ __('Alle :count gesicherten Stände entfernen? Die Notizen selbst bleiben unverändert.', ['count' => $versions]) }}">{{ __('Alle löschen') }}</button>
            </x-settings.row>
            <x-slot:footer>{{ __('Frühere Stände einer Notiz holst du über „Versionen …“ im Notizmenü zurück.') }}</x-slot:footer>
        </x-settings.section>

        <x-settings.section :title="__('Wartung')">
            <x-settings.row :label="__('Aufräumen')" :hint="__('Leert den abgelaufenen Papierkorb, entfernt verwaiste Dateien und baut den Suchindex neu. Läuft sonst stündlich von selbst.')">
                <button type="button" class="button" wire:click="maintenance" wire:loading.attr="disabled">{{ __('Jetzt aufräumen') }}</button>
            </x-settings.row>
        </x-settings.section>
    @else
        <x-settings.section :title="__('Papierkorb')">
            <x-settings.row :label="__('Aufbewahrung')" :hint="__('So lange bleibt Gelöschtes liegen. Die Frist stellt ein Admin ein.')">
                <span class="settings-row__value">{{ $trashPeriod->label() }}</span>
            </x-settings.row>
        </x-settings.section>
    @endcan
</div>
