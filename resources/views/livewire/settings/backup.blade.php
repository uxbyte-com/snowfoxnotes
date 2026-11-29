<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Sichern')"
                        :description="__('Lade die Sicherung regelmäßig herunter und bewahre sie an einem zweiten Ort auf.')">
        <x-settings.row :label="__('Was du siehst, als ZIP')" :hint="__('Notizen, Ordner, Labels, Vorlagen, Versionen, PDF-Anmerkungen und Dateien – ohne private Ordner anderer.')">
            {{-- A plain link: the browser writes the stream straight to disk. --}}
            <a class="button" href="{{ route('backup') }}" download><x-icon name="download" /> {{ __('Herunterladen') }}</a>
        </x-settings.row>
        {{-- For another app (App\Services\Export\MarkdownExport, EnexExport). Product and format names stay as they are. --}}
        <x-settings.row :label="__('Für andere Apps')" stacked
                        :hint="__('Was du siehst, ohne Papierkorb. Markdown für Obsidian, Notion, Joplin oder Logseq – Ordner bleiben Ordner. ENEX für Evernote oder Apple Notes – jeder Ordner wird ein Notizbuch.')">
            <div class="settings-row__buttons">
                <a class="button" href="{{ route('export.app', \App\Enums\ExportFormat::Markdown) }}" download><x-icon name="download" /> Markdown</a>
                <a class="button" href="{{ route('export.app', \App\Enums\ExportFormat::Evernote) }}" download><x-icon name="download" /> ENEX</a>
            </div>
        </x-settings.row>
        @can('admin')
            <x-settings.row :label="__('Ganze Instanz')" stacked
                            :hint="__('Alles auf diesem Server – auch die privaten Ordner aller Konten. Bewahre die Datei so sicher auf wie den Server selbst. Jede vollständige Sicherung wird hier vermerkt.')">
                <x-slot:details>
                    @if ($lastFullBackup)
                        <span class="settings-row__hint">{{ __('Zuletzt :when von :who.', ['when' => \App\Support\Format::fullDate($lastFullBackup['at']), 'who' => $lastFullBackup['by']]) }}</span>
                    @endif
                </x-slot:details>
                <a class="button" href="{{ route('backup.instance') }}" download><x-icon name="download" /> {{ __('Vollständig herunterladen') }}</a>
            </x-settings.row>
        @endcan
    </x-settings.section>

    {{-- A component of its own: it polls while a backup is under way, the rest of the page need not. --}}
    @can('admin')
        <livewire:settings.auto-backup-panel wire:key="settings-auto-backup" />
    @endcan

    <x-settings.section :title="__('Einlesen')">
        @can('admin')
            <x-settings.row :label="__('Sicherung einlesen')">
                <x-slot:details>
                    <span class="settings-row__hint">{!! __('Nimmt diese ZIP oder Sicherungen der alten App und <strong>ergänzt</strong> den Bestand – was hier neuer ist, bleibt.') !!}</span>
                    <span wire:loading wire:target="backup" class="settings-row__hint settings-row__hint--ok">{{ __('Wird eingelesen …') }}</span>
                </x-slot:details>
                <x-file-button accept=".json,.zip,application/json,application/zip" wire:model="backup">{{ __('Sicherung wählen …') }}</x-file-button>
            </x-settings.row>
        @endcan

        {{-- Exports of other apps, step by step (App\Services\Import\Importer, resources/js/components/settings.ts). --}}
        <x-settings.row :label="__('Aus Obsidian, Notion oder Evernote')" stacked>
            <x-slot:details>
                @if ($import === null)
                    <span class="settings-row__hint">{{ __('Obsidian: den Vault-Ordner als ZIP. Notion: Workspace exportieren als „Markdown & CSV“. Evernote: Notizbuch als .enex exportieren. Alles landet in einem neuen Ordner, den zuerst nur du siehst.') }}</span>
                    <span class="settings-row__hint settings-row__hint--ok" x-show="importUpload !== null" x-cloak
                          x-text="importUpload < 1 ? @js(__('Wird hochgeladen … :percent %')).replace(':percent', Math.round(importUpload * 100)) : @js(__('Wird geprüft …'))"></span>
                @elseif ($import->started())
                    <span class="settings-row__hint settings-row__hint--ok">{{ __(':done von :total Notizen aus :source eingelesen …', ['done' => \App\Support\Format::number($import->cursor), 'total' => \App\Support\Format::number($import->total()), 'source' => $import->source->label()]) }}</span>
                @else
                    <span class="settings-row__hint">
                        @if ($import->attachmentCount > 0)
                            {{ __('Gefunden in :source: :notes in :folders, dazu :files im Export.', ['source' => $import->source->label(), 'notes' => \App\Support\Format::count($import->total(), 'Notiz', 'Notizen'), 'folders' => \App\Support\Format::count($import->folderCount, 'Ordner', 'Ordner'), 'files' => \App\Support\Format::count($import->attachmentCount, 'Datei', 'Dateien')]) }}
                        @else
                            {{ __('Gefunden in :source: :notes in :folders.', ['source' => $import->source->label(), 'notes' => \App\Support\Format::count($import->total(), 'Notiz', 'Notizen'), 'folders' => \App\Support\Format::count($import->folderCount, 'Ordner', 'Ordner')]) }}
                        @endif
                    </span>
                @endif
            </x-slot:details>
            @if ($import === null)
                <div x-show="importUpload === null">
                    <x-file-button accept=".zip,.enex,application/zip"
                                   x-on:change="uploadImport($wire, $event.target.files[0], (share) => importUpload = share).finally(() => importUpload = null); $event.target.value = ''">{{ __('Export wählen …') }}</x-file-button>
                </div>
            @else
                <div class="settings-row__buttons" x-show="!importRunning">
                    <button type="button" class="button" wire:click="cancelImport"
                            @if ($import->started()) wire:confirm="{{ __('Den Import anhalten? Was schon eingelesen ist, bleibt.') }}" @endif>{{ __('Abbrechen') }}</button>
                    <button type="button" class="button button--primary" x-on:click="runImport($wire)">{{ $import->started() ? __('Weiter einlesen') : __('Jetzt einlesen') }}</button>
                </div>
            @endif
        </x-settings.row>

        <x-settings.row :label="__('Markdown-Dateien')" :hint="__('Jede Datei wird eine neue Notiz. Am Rechner geht es auch per Ziehen in die Liste.')">
            <x-file-button multiple accept=".md,.markdown,.txt,text/markdown,text/plain"
                           x-on:change="importMarkdown($wire, [...$event.target.files]); $event.target.value = ''">{{ __('Dateien wählen …') }}</x-file-button>
        </x-settings.row>
    </x-settings.section>
</div>
