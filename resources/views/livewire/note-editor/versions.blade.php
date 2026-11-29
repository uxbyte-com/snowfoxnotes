{{-- The stored versions of a note. --}}
<div class="overlay overlay--dim"
     x-data="versionsDialog"
     x-on:keydown.escape.window="$wire.closeDialog()"
     x-on:click.self="$wire.closeDialog()">
    <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="versions-title" tabindex="-1">
        <h2 class="dialog__title" id="versions-title">{{ __('Versionen') }}</h2>
        <p class="dialog__text">
            @if ($versions->isEmpty())
                {{ __('Für diese Notiz gibt es noch keine gesicherten Stände. Sie entstehen beim Weiterschreiben von selbst.') }}
            @else
                {{ __('Frühere Stände von „:title“. Es werden höchstens :max behalten.', ['title' => trim($model->title) ?: __('Ohne Titel'), 'max' => $maxVersions]) }}
            @endif
        </p>

        @if ($versions->isNotEmpty())
            <ul class="versions">
                @foreach ($versions as $version)
                    <li class="versions__item" wire:key="v-{{ $version->id }}">
                        <button type="button" class="versions__head"
                                x-bind:aria-expanded="String(open === {{ $version->id }})"
                                x-on:click="open = open === {{ $version->id }} ? null : {{ $version->id }}">
                            <x-icon name="clock" />
                            <span class="versions__when">
                                {{ \App\Support\Format::fullDate($version->saved_at) }}
                                @if ($version->reason->historyNote())
                                    · {{ $version->reason->historyNote() }}
                                @endif
                            </span>
                            <x-icon name="chevronRight" class="versions__arrow" x-bind:class="{ 'versions__arrow--open': open === {{ $version->id }} }" />
                        </button>
                        <template x-if="open === {{ $version->id }}">
                            <div>
                                <p class="versions__preview">{{ \App\Support\Text\Markdown::plainText($version->markdown, 400) ?: __('(leer)') }}</p>
                                @can('write')
                                    <div class="versions__actions">
                                        <button type="button" class="pill-button" wire:click="restoreVersion({{ $version->id }})">{{ __('Diesen Stand zurückholen') }}</button>
                                    </div>
                                @endcan
                            </div>
                        </template>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="dialog__actions">
            @if ($versions->isNotEmpty())
                @can('write')
                    <button type="button" class="button button--danger" wire:click="clearVersions"
                            wire:confirm="{{ __(':count gesicherte Stände entfernen? Die Notiz selbst bleibt unverändert.', ['count' => $versions->count()]) }}">{{ __('Verlauf leeren') }}</button>
                @endcan
            @endif
            <button type="button" class="button button--primary" wire:click="closeDialog">{{ __('Fertig') }}</button>
        </div>
    </div>
</div>
