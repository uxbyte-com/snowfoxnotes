{{--
    The inbox: notes one was called into. Title and excerpt are a snapshot
    from the moment of the mention.
--}}
@php $unseen = $mentions->whereNull('seen_at')->count(); @endphp
@if ($mentions->isEmpty())
    <x-empty-state icon="inbox" :title="__('Nichts Neues')" :text="__('Wer dich mit „@“ in einer Notiz nennt, landet hier. Umgekehrt genauso: Tippe im Text ein „@“, um jemanden zu rufen.')" />
@else
    <div class="inbox">
        @if ($unseen > 0)
            <div class="inbox__header">
                <span>{{ \App\Support\Format::count($unseen, 'neue Erwähnung', 'neue Erwähnungen') }}</span>
                <button type="button" class="text-button" wire:click="markAllSeen">{{ __('Alle gelesen') }}</button>
            </div>
        @endif
        @foreach ($mentions as $mention)
            @php $alive = $aliveNotes->has($mention->note_id); @endphp
            <article wire:key="mention-{{ $mention->id }}" @class(['inbox__item', 'inbox__item--new' => $mention->seen_at === null])>
                <button type="button" class="inbox__open" @disabled(! $alive)
                        title="{{ $alive ? __('Notiz öffnen') : __('Diese Notiz gibt es nicht mehr') }}"
                        wire:click="openMention('{{ $mention->id }}')">
                    <span class="inbox__from">
                        <x-icon name="person" />
                        {{ $mention->from_user_id === auth()->id() ? __('Du selbst') : ($mention->from?->name ?? __('Jemand')) }}
                        <span class="inbox__date">{{ \App\Support\Format::listDate($mention->updated_at) }}</span>
                    </span>
                    <span class="inbox__title">{{ $mention->title ?: __('Ohne Titel') }}</span>
                    @if ($mention->excerpt)
                        <span class="inbox__excerpt">{{ $mention->excerpt }}</span>
                    @endif
                    @unless ($alive)
                        <span class="inbox__missing"><x-icon name="info" /> {{ __('Gelöscht') }}</span>
                    @endunless
                </button>
                <div class="inbox__actions">
                    <button type="button" class="icon-button icon-button--quiet"
                            title="{{ $mention->seen_at ? __('Wieder als neu markieren') : __('Als gesehen markieren') }}"
                            aria-label="{{ $mention->seen_at ? __('Wieder als neu markieren') : __('Als gesehen markieren') }}"
                            aria-pressed="{{ $mention->seen_at ? 'true' : 'false' }}"
                            wire:click="markSeen('{{ $mention->id }}', {{ $mention->seen_at ? 'false' : 'true' }})">
                        <x-icon :name="$mention->seen_at ? 'restore' : 'check'" />
                    </button>
                    <button type="button" class="icon-button icon-button--quiet" title="{{ __('Aus dem Posteingang entfernen') }}"
                            aria-label="{{ __('Aus dem Posteingang entfernen') }}" wire:click="removeMention('{{ $mention->id }}')">
                        <x-icon name="close" />
                    </button>
                </div>
            </article>
        @endforeach
    </div>
@endif
