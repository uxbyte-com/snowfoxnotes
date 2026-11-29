{{-- Without the right to use the AI the shell stays empty: no button, no panel, no edge swipe. --}}
<div class="assistant-host" @if ($allowed) wire:ignore x-data="assistant(@js($config))" @endif>
@if ($allowed)
    {{-- While the panel is open the button disappears: the panel brings its own close button.
         On phones the assistant comes in with a swipe from the edge – the button only if the
         device settings ask for it. Large phones held sideways get the wide layout, where the
         swipe is off: they always keep the button. --}}
    <button type="button" class="ai-fab" title="{{ __('AI-Assistant öffnen') }}" aria-label="{{ __('AI-Assistant öffnen') }}"
            x-show="!open && (!phone || !compact || $store.prefs.assistantAccess === 'button')" x-on:click="show()">
        <x-icon name="sparkles" />
    </button>

    <template x-if="open">
        <div class="ai-panel" role="dialog" aria-label="{{ __('AI-Assistant') }}">
            <header class="ai-panel__header">
                <x-icon name="sparkles" class="ai-panel__mark" />
                {{-- Who answers stays in sight: people should know they talk to an AI, and which one. --}}
                <span class="ai-panel__heading">
                    <span class="ai-panel__title">{{ __('AI-Assistant') }}</span>
                    <span class="ai-panel__source">{{ $provider }}@if ($model) · {{ $model }}@endif</span>
                </span>
                <div class="pane__spacer"></div>
                <button type="button" class="icon-button icon-button--quiet" title="{{ __('Verlauf leeren') }}" aria-label="{{ __('Verlauf leeren') }}"
                        x-show="entries.length > 0" x-on:click="clear()">
                    <x-icon name="trash" />
                </button>
                <button type="button" class="icon-button icon-button--quiet" title="{{ __('Schließen') }}" aria-label="{{ __('Schließen') }}" x-on:click="hide()">
                    <x-icon name="close" />
                </button>
            </header>

            <div class="ai-panel__context" x-show="noteTitle">
                <x-icon name="note" />
                <span x-text="@js(__('Bezieht sich auf „:title“')).replace(':title', () => noteTitle)"></span>
            </div>

            <div class="ai-panel__scroll" x-ref="scroll">
                <template x-if="entries.length === 0">
                    <div class="ai-panel__setup">
                        <p class="empty-state__text">{{ __('Frag nach einer Zusammenfassung, lass Notizen anlegen oder einen Absatz umformulieren.') }}</p>
                        <p class="ai-panel__notice">
                            <x-icon name="info" />
                            <span>
                                {{ __('Die Antworten schreibt eine KI. Sie können falsch sein.') }}
                                @if ($external)
                                    {{ __('Was du hier schreibst und die Notizen, die der AI-Assistant liest, gehen über deinen Server an :provider.', ['provider' => $provider]) }}
                                @else
                                    {{ __('Was du hier schreibst und die Notizen, die der AI-Assistant liest, gehen an den eigenen KI-Server dieser Instanz.') }}
                                @endif
                            </span>
                        </p>
                        <div class="ai-panel__suggestions">
                            <template x-for="suggestion in suggestions" :key="suggestion">
                                <button type="button" class="ai-suggestion" x-on:click="send(suggestion)" x-text="suggestion"></button>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-for="entry in entries" :key="entry.id">
                    <div class="ai-entry">
                        <div class="ai-bubble ai-bubble--user" x-show="entry.role === 'user'" x-text="entry.text"></div>
                        <div class="ai-bubble ai-bubble--error" x-show="entry.role === 'error'">
                            <x-icon name="info" />
                            <span x-text="entry.text"></span>
                        </div>
                        <div class="ai-bubble ai-bubble--assistant" x-show="entry.role === 'assistant' && entry.text.trim()">
                            <div class="ai-md" x-html="render(entry.text)"></div>
                        </div>
                        <template x-for="action in (entry.actions || [])" :key="action.callId">
                            <div class="ai-action" x-bind:class="'ai-action--' + action.status" x-data="{ expanded: false }">
                                <div class="ai-action__head">
                                    <span x-html="icon(action.status === 'applied' ? 'check' : action.status === 'rejected' ? 'close' : 'note')"></span>
                                    <span class="ai-action__title" x-text="action.title"></span>
                                </div>
                                <p class="ai-action__detail" x-show="action.detail" x-text="action.detail"></p>
                                <template x-if="action.preview">
                                    <div>
                                        <button type="button" class="ai-action__toggle" x-on:click="expanded = !expanded"
                                                x-text="expanded ? @js(__('Vorschau ausblenden')) : @js(__('Vorschau ansehen'))"></button>
                                        <div class="ai-action__preview" x-show="expanded">
                                            <p class="ai-action__before" x-show="action.preview.before" x-text="action.preview.before"></p>
                                            <p class="ai-action__after" x-text="action.preview.after"></p>
                                        </div>
                                    </div>
                                </template>
                                <div class="ai-action__buttons" x-show="action.status === 'pending'">
                                    <button type="button" class="pill-button pill-button--quiet" x-bind:disabled="busy" x-on:click="decide(action.callId, false)">{{ __('Verwerfen') }}</button>
                                    <button type="button" class="pill-button" x-bind:disabled="busy" x-on:click="decide(action.callId, true)">{{ __('Übernehmen') }}</button>
                                </div>
                                <p class="ai-action__status" x-show="action.status !== 'pending'"
                                   x-text="({ applied: @js(__('Übernommen')), rejected: @js(__('Verworfen')), failed: action.error || @js(__('Fehlgeschlagen')) })[action.status]"></p>
                            </div>
                        </template>
                    </div>
                </template>

                <div class="ai-bubble ai-bubble--assistant ai-bubble--busy" x-show="busy">
                    <span class="ai-dots"><i></i><i></i><i></i></span>
                </div>
            </div>

            <div class="ai-batch" x-show="pendingCount() > 1">
                <span class="ai-batch__label" x-text="@js(__(':count Änderungen vorgeschlagen')).replace(':count', pendingCount())"></span>
                <button type="button" class="pill-button pill-button--quiet" x-bind:disabled="busy" x-on:click="decideAll(false)">{{ __('Alle verwerfen') }}</button>
                <button type="button" class="pill-button" x-bind:disabled="busy" x-on:click="decideAll(true)">{{ __('Alle übernehmen') }}</button>
            </div>

            <div class="ai-panel__composer">
                <template x-if="recording">
                    <div class="voice voice--recording">
                        <button type="button" class="voice__cancel" aria-label="{{ __('Aufnahme verwerfen') }}" x-on:click="stopRecording(false)">
                            <x-icon name="close" />
                        </button>
                        <span class="voice__pulse" aria-hidden="true"></span>
                        <span class="voice__time" x-text="recordTime()"></span>
                        <span class="voice__hint">{{ __('Ich höre zu …') }}</span>
                        <button type="button" class="voice__stop" aria-label="{{ __('Aufnahme beenden') }}" x-on:click="stopRecording(true)">
                            <x-icon name="stop" />
                        </button>
                    </div>
                </template>
                <template x-if="transcribing">
                    <div class="voice">
                        <span class="spinner spinner--small"></span>
                        <span class="voice__hint">{{ __('Wird übertragen …') }}</span>
                    </div>
                </template>
                <button type="button" class="ai-panel__mic" title="{{ __('Sprechen') }}" aria-label="{{ __('Sprechen') }}"
                        x-show="!recording && !transcribing && canRecord()"
                        x-bind:disabled="!configured || awaiting || busy" x-on:click="startRecording()">
                    <x-icon name="mic" />
                </button>
                <textarea class="ai-panel__input" rows="1" x-ref="input" x-model="draft"
                          x-show="!recording && !transcribing"
                          x-bind:placeholder="awaiting ? @js(__('Erst die Vorschläge entscheiden …')) : @js(__('Nachricht …'))"
                          x-bind:disabled="!configured || awaiting"
                          x-on:input="grow($event.target)"
                          x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); submit() }"></textarea>
                <button type="button" class="ai-panel__send ai-panel__send--stop" aria-label="{{ __('Abbrechen') }}" x-show="busy" x-on:click="cancel()">
                    <x-icon name="stop" />
                </button>
                <button type="button" class="ai-panel__send" aria-label="{{ __('Senden') }}" x-show="!busy && !recording && !transcribing"
                        x-bind:disabled="!draft.trim() || !configured || awaiting" x-on:click="submit()">
                    <x-icon name="send" class="icon--filled" />
                </button>
            </div>
            <div class="voice__error" role="alert" x-show="voiceError" x-text="voiceError"></div>
        </div>
    </template>
@endif
</div>
