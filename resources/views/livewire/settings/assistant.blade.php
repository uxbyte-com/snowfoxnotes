@use('App\Enums\AiProvider')
<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('AI-Assistant')"
                        :description="__('Der Chat unten rechts und „Mit KI bearbeiten“ im Editor. Aus, bis du hier einen Dienst wählst. Danach nutzen ihn alle Konten, die KI nutzen dürfen.')">
        <x-settings.row :label="__('Dienst')">
            <x-slot:details>
                <span class="settings-row__hint">{{ match ($chat) {
                    null => __('Ausgeschaltet. Niemand sieht den AI-Assistant, und keine Notiz verlässt die Instanz.'),
                    AiProvider::Local => __('Nachrichten und die Notizen, die der AI-Assistant liest, gehen an deinen eigenen Server.'),
                    default => __('Nachrichten und die Notizen, die der AI-Assistant liest, gehen über deinen Server an :provider.', ['provider' => $chat->label()]),
                } }}</span>
            </x-slot:details>
            <x-segmented :label="__('Wer im AI-Assistant antwortet')">
                <x-segmented.option :checked="$chat === null" wire:click="setChatProvider('')">{{ __('Aus') }}</x-segmented.option>
                @foreach (AiProvider::cases() as $option)
                    <x-segmented.option :checked="$chat === $option" wire:click="setChatProvider('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>

        @if ($chat)
            <x-settings.row :label="__('Modell')" stacked>
                <x-slot:details>
                    @if ($chatStatus)
                        <span @class(['settings-row__hint', 'settings-row__hint--ok' => $chatStatus['kind'] === 'ok', 'settings-row__hint--danger' => $chatStatus['kind'] !== 'ok'])>{{ $chatStatus['text'] }}</span>
                    @elseif (! $reachable[$chat->value])
                        <span class="settings-row__hint">{{ $chat === AiProvider::Local ? __('Trag unten die Adresse deines Servers ein.') : __('Trag unten den Schlüssel für :provider ein.', ['provider' => $chat->label()]) }}</span>
                    @elseif ($chat->defaultChatModel())
                        <span class="settings-row__hint">{{ __('Leer lassen für :model.', ['model' => $chat->defaultChatModel()]) }}</span>
                    @elseif (! $assistantOn)
                        <span class="settings-row__hint">{{ __('Noch kein Modell gewählt. Teste unten den Zugang – dann schlägt das Feld vor, was :provider gerade anbietet.', ['provider' => $chat->label()]) }}</span>
                    @endif
                </x-slot:details>
                <div class="settings-row__fields settings-row__fields--inline">
                    <input class="field__input" type="text" wire:model.blur="chatModel" list="ai-chat-models" placeholder="{{ $chat->defaultChatModel() ?? __('Modell wählen') }}"
                           aria-label="{{ __('Modell für den AI-Assistant') }}" autocomplete="off" spellcheck="false">
                    <datalist id="ai-chat-models">
                        @foreach ($models[$chat->value] ?? [] as $id)
                            <option value="{{ $id }}"></option>
                        @endforeach
                    </datalist>
                    <button type="button" class="button" wire:click="testChat" wire:loading.attr="disabled" wire:target="testChat" @disabled(! $assistantOn)>
                        <span wire:loading.remove wire:target="testChat">{{ __('Testen') }}</span>
                        <span wire:loading wire:target="testChat">{{ __('Prüfe …') }}</span>
                    </button>
                </div>
            </x-settings.row>
        @endif
    </x-settings.section>

    <x-settings.section :title="__('Diktat')"
                        :description="__('Sprechen statt tippen im AI-Assistant. Die Aufnahme geht über deinen Server an den Dienst und wird dort zu Text.')">
        <x-settings.row :label="__('Dienst')">
            <x-segmented :label="__('Wer das Diktat schreibt')">
                <x-segmented.option :checked="$dictation === null" wire:click="setTranscribeProvider('')">{{ __('Aus') }}</x-segmented.option>
                @foreach (AiProvider::cases() as $option)
                    <x-segmented.option :checked="$dictation === $option" wire:click="setTranscribeProvider('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>

        @if ($dictation)
            <x-settings.row :label="__('Modell')" stacked>
                <x-slot:details>
                    @if ($dictation->defaultTranscribeModel())
                        <span class="settings-row__hint">{{ __('Leer lassen für :model.', ['model' => $dictation->defaultTranscribeModel()]) }}</span>
                    @elseif (! $dictationOn)
                        <span class="settings-row__hint">{{ __('Noch kein Modell gewählt. Teste unten den Zugang – dann schlägt das Feld vor, was :provider gerade anbietet.', ['provider' => $dictation->label()]) }}</span>
                    @endif
                </x-slot:details>
                <div class="settings-row__fields settings-row__fields--inline">
                    <input class="field__input" type="text" wire:model.blur="transcribeModel" list="ai-transcribe-models" placeholder="{{ $dictation->defaultTranscribeModel() ?? __('Modell wählen') }}"
                           aria-label="{{ __('Modell für das Diktat') }}" autocomplete="off" spellcheck="false">
                    <datalist id="ai-transcribe-models">
                        @foreach ($models[$dictation->value] ?? [] as $id)
                            <option value="{{ $id }}"></option>
                        @endforeach
                    </datalist>
                </div>
            </x-settings.row>
        @endif
    </x-settings.section>

    @foreach ($accesses as $access)
        @if ($access === AiProvider::Local)
            <x-settings.section :title="__('Eigener Server')"
                                :description="__('Alles, was die OpenAI-Schnittstelle spricht, zum Beispiel Ollama, LM Studio oder LocalAI. Die Adresse endet meist auf /v1. Die Notizen verlassen dann deine eigene Hardware nicht.')">
                <x-settings.row :label="__('Adresse')" stacked>
                    <x-slot:details>
                        @if ($accessStatus['local'] ?? null)
                            <span @class(['settings-row__hint', 'settings-row__hint--ok' => $accessStatus['local']['kind'] === 'ok', 'settings-row__hint--danger' => $accessStatus['local']['kind'] !== 'ok'])>{{ $accessStatus['local']['text'] }}</span>
                        @endif
                        @error('localUrl')
                            <span class="settings-row__hint settings-row__hint--danger">{{ $message }}</span>
                        @enderror
                    </x-slot:details>
                    <div class="settings-row__fields settings-row__fields--inline">
                        <input class="field__input" type="url" wire:model="localUrl" placeholder="http://localhost:11434/v1" aria-label="{{ __('Adresse des eigenen Servers') }}" autocomplete="off" spellcheck="false">
                        <button type="button" class="button" wire:click="saveLocalUrl" wire:loading.attr="disabled" wire:target="saveLocalUrl">
                            <span wire:loading.remove wire:target="saveLocalUrl">{{ __('Sichern und testen') }}</span>
                            <span wire:loading wire:target="saveLocalUrl">{{ __('Prüfe …') }}</span>
                        </button>
                    </div>
                </x-settings.row>
                <x-settings.row :label="__('Schlüssel (falls nötig)')" stacked>
                    <div class="settings-row__fields settings-row__fields--inline">
                        <input class="field__input" type="password" wire:model="localKey" aria-label="{{ __('Schlüssel für den eigenen Server') }}"
                               placeholder="{{ $stored['local'] ? __('•••••••• hinterlegt') : __('Meist nicht nötig') }}" autocomplete="off" spellcheck="false">
                        <button type="button" class="button" wire:click="testAccess('local')" wire:loading.attr="disabled" wire:target="testAccess('local')">{{ $localKey !== '' ? __('Sichern und testen') : __('Testen') }}</button>
                        @if ($stored['local'])
                            <button type="button" class="button button--danger-quiet" wire:click="forgetKey('local')" wire:confirm="{{ __('Den Schlüssel für den eigenen Server entfernen?') }}">{{ __('Entfernen') }}</button>
                        @endif
                    </div>
                </x-settings.row>
            </x-settings.section>
        @else
            <x-settings.api-key-field :label="$access->label()" :provider="$access"
                                      :model="$access->value.'Key'" :test="'testAccess(\''.$access->value.'\')'" :typed="($access === AiProvider::Openai ? $openaiKey : $mistralKey) !== ''" :stored="$stored[$access->value]"
                                      :placeholder="$access === AiProvider::Openai ? 'sk-…' : ''" :status="$accessStatus[$access->value] ?? null"
                                      :hint="$access === AiProvider::Mistral ? __('Wird verschlüsselt auf dem Server gespeichert. Derselbe Schlüssel gilt auch für die Texterkennung.') : __('Wird verschlüsselt auf dem Server gespeichert und nie wieder angezeigt.')"
                                      :forget-confirm="$access === AiProvider::Mistral ? __('Den Mistral-Schlüssel vom Server entfernen? Die Texterkennung mit Mistral hört dann auch auf.') : __('Den Schlüssel für :provider vom Server entfernen?', ['provider' => $access->label()])" />
        @endif
    @endforeach
</div>
