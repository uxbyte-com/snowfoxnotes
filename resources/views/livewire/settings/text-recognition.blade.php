@use('App\Enums\OcrMode')
@use('App\Support\Format')
<div class="settings__inner" x-data="{ live: null }" x-on:pdf-text.window="live = $event.detail" x-on:pdf-text-start.window="pumpPdfText()">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Text in PDFs')"
                        :description="__('Text, den ein PDF schon enthält, liest der Browser selbst aus. Dafür braucht es nichts weiter, und nichts verlässt die Instanz. Hier geht es um Scans, also Seiten, die nur als Bild vorliegen.')">
        <x-settings.row :label="__('Scan-Seiten')">
            <x-slot:details>
                <span class="settings-row__hint">{{ match ($mode) {
                    OcrMode::Off => __('Scans bleiben ohne Text. Die Suche findet nur, was im PDF schon als Text steht.'),
                    OcrMode::Browser => __('Tesseract läuft an Computern im Browser, solange die App offen ist. Die Seiten bleiben auf deinen Geräten. Beim ersten Mal lädt der Browser etwa 8 MB von diesem Server, und Handschrift erkennt es kaum.'),
                    OcrMode::Mistral => __('Meist die bessere Erkennung, auch bei Tabellen und Handschrift. PDFs mit Scan-Seiten gehen dafür als ganze Datei zu Mistral. Reine Text-PDFs bleiben hier.'),
                } }}</span>
            </x-slot:details>
            <x-segmented :label="__('Wer Scan-Seiten liest')">
                @foreach (OcrMode::cases() as $option)
                    <x-segmented.option :checked="$mode === $option" wire:click="setMode('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>

        @if (($pdfTextPause && ! $mistralStatus) || $pdfText['done'] + $pdfText['pending'] + $pdfText['failed'] > 0)
        <x-settings.row :label="__('Gelesene PDFs')">
            <x-slot:details>
                @if ($pdfTextPause && ! $mistralStatus)
                    <span class="settings-row__hint settings-row__hint--danger">{{ __('Erkennung ruht: :reason', ['reason' => $pdfTextPause]) }}</span>
                @endif
                <span class="settings-row__hint" x-show="live" x-cloak x-text="live && pdfTextSummary(live)"></span>
                <span class="settings-row__hint" x-show="!live">
                    {{ __(':pdfs gelesen (:pages)', ['pdfs' => Format::count($pdfText['done'], 'PDF', 'PDFs'), 'pages' => Format::count($pdfText['pages'], 'Seite', 'Seiten')]) }}@if ($pdfText['pending']) · {{ __(':count warten', ['count' => $pdfText['pending']]) }}@endif @if ($pdfText['failed']) · {{ __(':count fehlgeschlagen', ['count' => $pdfText['failed']]) }} @endif
                </span>
            </x-slot:details>
            <div class="settings-row__buttons">
                @if ($pdfText['pending'] > 0)
                    <button type="button" class="button" wire:click="startPdfText">{{ __('Jetzt lesen') }}</button>
                @endif
                @if ($pdfText['failed'] > 0)
                    <button type="button" class="button" wire:click="retryPdfText">{{ __('Fehlgeschlagene erneut') }}</button>
                @endif
                @if ($mode !== OcrMode::Off && $pdfText['done'] > 0)
                    <button type="button" class="button" wire:click="redoPdfText"
                            wire:confirm="{{ $mode === OcrMode::Mistral ? __('Alle :count PDFs noch einmal lesen? Scan-Seiten kosten bei Mistral erneut.', ['count' => $pdfText['done']]) : __('Alle :count PDFs noch einmal lesen?', ['count' => $pdfText['done']]) }}">{{ __('Alle neu lesen') }}</button>
                @endif
            </div>
        </x-settings.row>
        @endif
    </x-settings.section>

    @if ($mode === OcrMode::Mistral)
        <x-settings.api-key-field label="Mistral" :provider="\App\Enums\AiProvider::Mistral"
                                  model="mistralKey" test="testMistral" :typed="$mistralKey !== ''" :stored="$hasMistral"
                                  :placeholder="__('Mistral-Schlüssel')" :status="$mistralStatus"
                                  :hint="__('Mistral rechnet über deinen Schlüssel ab, je nach Modell und Menge pro Seite. Die Datei wird dort nach dem Lesen gelöscht.')"
                                  :forget-confirm="__('Den Mistral-Schlüssel vom Server entfernen? Erkannter Text bleibt.')">
            <x-settings.row :label="__('Private Ordner einbeziehen')" :hint="__('Aus: Scans aus Ordnern, die nur bestimmte Personen sehen, bleiben hier und werden im Browser erkannt.')">
                <input type="checkbox" class="switch" aria-label="{{ __('Private Ordner einbeziehen') }}" @checked($sendPrivate) wire:change="setSendPrivate($event.target.checked)">
            </x-settings.row>
        </x-settings.api-key-field>
    @endif
</div>
