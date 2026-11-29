{{--
    Follows the account to every device ($store.prefs, ACCOUNT_KEYS) – the browser hands each choice to the
    server, which applies start view and default folder itself (App\Support\AccountPreferences).
    $folders: [id => path] of every folder; $dailyTemplates: [id => name] of the templates of one note.
    The sidebar rows are App\Support\AccountPreferences::SIDEBAR_ROWS – templates only for those who write.
--}}
<div class="settings__inner">
    <x-settings.section :title="__('Start')">
        <x-settings.row :label="__('Beim Öffnen zeigen')" :hint="__('Was du siehst, wenn du Snowfox ohne bestimmte Notiz öffnest.')">
            <select class="field__input settings-row__input" aria-label="{{ __('Startansicht') }}"
                    x-bind:value="$store.prefs.startView" x-on:change="$store.prefs.set('startView', $event.target.value)">
                <option value="all">{{ __('Alle Notizen') }}</option>
                <option value="pinned">{{ __('Angeheftet') }}</option>
                <option value="inbox">{{ __('Posteingang') }}</option>
                <option value="calendar">{{ __('Kalender – heute') }}</option>
                @if ($folders !== [])
                    <optgroup label="{{ __('Ordner') }}">
                        @foreach ($folders as $id => $path)
                            <option value="folder:{{ $id }}">{{ $path }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
        </x-settings.row>
        <x-settings.row :label="__('Neue Notizen landen in')" :hint="__('Wenn du gerade keinen Ordner offen hast – etwa unter „Alle Notizen“.')">
            <select class="field__input settings-row__input" aria-label="{{ __('Ordner für neue Notizen') }}"
                    x-bind:value="$store.prefs.defaultFolder ?? ''" x-on:change="$store.prefs.set('defaultFolder', $event.target.value || null)">
                <option value="">{{ __('Oberste Ebene') }}</option>
                @foreach ($folders as $id => $path)
                    <option value="{{ $id }}">{{ $path }}</option>
                @endforeach
            </select>
        </x-settings.row>
    </x-settings.section>

    {{-- Switched off rows disappear before the first paint (<html data-hide>); the views stay reachable by address. --}}
    <x-settings.section :title="__('Seitenleiste')">
        @foreach (['inbox' => __('Posteingang'), 'pinned' => __('Angeheftet'), 'calendar' => __('Kalender'), 'templates' => __('Vorlagen'), 'media' => __('Mediathek'), 'offline' => __('Offline verfügbar')] as $row => $label)
            @continue($row === 'templates' && ! auth()->user()?->canWrite())
            <x-settings.row as="label" :label="$label">
                <input type="checkbox" class="switch" x-bind:checked="$store.prefs.shows(@js($row))" x-on:change="$store.prefs.showRow(@js($row), $event.target.checked)">
            </x-settings.row>
        @endforeach
        <x-slot:footer>{{ __('„Alle Notizen“, Ordner und Papierkorb stehen immer da.') }}</x-slot:footer>
    </x-settings.section>

    <x-settings.section :title="__('Kalender')">
        <x-settings.row :label="__('Woche beginnt am')">
            <select class="field__input settings-row__input" aria-label="{{ __('Erster Tag der Woche') }}"
                    x-bind:value="$store.prefs.weekStart" x-on:change="$store.prefs.set('weekStart', $event.target.value)">
                <option value="monday">{{ __('Montag') }}</option>
                <option value="sunday">{{ __('Sonntag') }}</option>
            </select>
        </x-settings.row>
        <x-settings.row :label="__('Vorlage für Tagesnotizen')" :hint="__('Was eine neue Tagesnotiz im Kalender mitbringt. Platzhalter wie :example nennen den Tag im Kalender, nicht heute.', ['example' => \App\Support\Text\Placeholders::token('datum')])">
            <select class="field__input settings-row__input" aria-label="{{ __('Vorlage für Tagesnotizen') }}"
                    x-bind:value="$store.prefs.dailyTemplate ?? ''" x-on:change="$store.prefs.set('dailyTemplate', $event.target.value || null)">
                <option value="">{{ __('Keine – leere Notiz mit dem Tag als Titel') }}</option>
                @foreach ($dailyTemplates as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </x-settings.row>
    </x-settings.section>

    {{-- The morning reminder (App\Services\Reminders\Reminders): what and when follow the account, push is per device (lib/push.ts). --}}
    <x-settings.section :title="__('Erinnerungen')"
                        :description="__('Einmal am Morgen, was heute ansteht – nur wenn etwas ansteht.')">
        <x-settings.row as="label" :label="__('Morgens erinnern')">
            <input type="checkbox" class="switch" x-bind:checked="$store.prefs.remindAt !== ''"
                   x-on:change="$store.prefs.set('remindAt', $event.target.checked ? '07:30' : '')">
        </x-settings.row>
        <div x-show="$store.prefs.remindAt !== ''" x-cloak>
            <x-settings.row :label="__('Um')">
                <input type="time" class="field__input settings-row__input" step="900" aria-label="{{ __('Uhrzeit der Erinnerung') }}"
                       x-bind:value="$store.prefs.remindAt" x-on:change="$event.target.value && $store.prefs.set('remindAt', $event.target.value)">
            </x-settings.row>
            @foreach (['remindTasks' => __('Fällige Aufgaben'), 'remindNotes' => __('Notizen für heute'), 'remindInbox' => __('Neues im Posteingang')] as $key => $label)
                <x-settings.row as="label" :label="$label">
                    <input type="checkbox" class="switch" x-bind:checked="$store.prefs.{{ $key }}" x-on:change="$store.prefs.set('{{ $key }}', $event.target.checked)">
                </x-settings.row>
            @endforeach
            <x-settings.row as="label" :label="__('Per E-Mail')"
                            :hint="! $reminders['mail'] ? __('Diese Instanz verschickt keine Mails – ein Admin richtet das unter E-Mail-Versand ein.') : ($reminders['email'] !== null ? __('An :email.', ['email' => $reminders['email']]) : __('Dafür braucht dein Konto eine bestätigte E-Mail-Adresse – unter Konto.'))">
                <input type="checkbox" class="switch" @disabled(! $reminders['mail'] || $reminders['email'] === null)
                       x-bind:checked="$store.prefs.remindByMail && {{ $reminders['mail'] && $reminders['email'] !== null ? 'true' : 'false' }}"
                       x-on:change="$store.prefs.set('remindByMail', $event.target.checked)">
            </x-settings.row>
            <x-settings.row :label="__('Push auf diesem Gerät')">
                <x-slot:details>
                    <span class="settings-row__hint" x-show="push === 'on'">{{ __('Dieses Gerät bekommt die Erinnerung als Mitteilung.') }}</span>
                    <span class="settings-row__hint" x-show="push === 'off'">{{ __('Jedes Gerät schaltest du für sich ein – Handy, Laptop, Tablet.') }}</span>
                    <span class="settings-row__hint" x-show="push === 'denied'">{{ __('Der Browser blockiert Mitteilungen dieser Seite – erlaube sie in den Website-Einstellungen.') }}</span>
                    <span class="settings-row__hint" x-show="push === 'install'">{{ __('Auf iPhone und iPad: erst über Teilen → „Zum Home-Bildschirm“ hinzufügen, dann dort einschalten.') }}</span>
                    <span class="settings-row__hint" x-show="push === 'unsupported'">{{ __('Dieser Browser kann keine Push-Mitteilungen.') }}</span>
                </x-slot:details>
                <button type="button" class="button" x-show="push === 'on' || push === 'off'" x-bind:disabled="pushBusy"
                        x-on:click="togglePush(@js($reminders['pushKey']))"
                        x-text="push === 'on' ? @js(__('Ausschalten')) : @js(__('Einschalten'))"></button>
            </x-settings.row>
            <x-settings.row :label="__('Ausprobieren')">
                <x-slot:details>
                    <span class="settings-row__hint settings-row__hint--ok" x-show="reminderOutcome !== null" x-text="reminderOutcome"></span>
                </x-slot:details>
                <button type="button" class="button" x-on:click="testReminder()">{{ __('Jetzt schicken') }}</button>
            </x-settings.row>
        </div>
    </x-settings.section>

    <x-settings.section :title="__('Liste und Editor')">
        <x-settings.row as="label" :label="__('Textvorschau in der Liste')" :hint="__('Aus: nur Titel – mehr Notizen auf einen Blick.')">
            <input type="checkbox" class="switch" x-bind:checked="$store.prefs.listPreview" x-on:change="$store.prefs.set('listPreview', $event.target.checked)">
        </x-settings.row>
        <x-settings.row as="label" :label="__('Rechtschreibprüfung')" :hint="__('Unterstreicht Tippfehler beim Schreiben – mit dem Wörterbuch deines Browsers.')">
            <input type="checkbox" class="switch" x-bind:checked="$store.prefs.spellcheck" x-on:change="$store.prefs.set('spellcheck', $event.target.checked)">
        </x-settings.row>
        <x-slot:footer>{{ __('Gilt für dein Konto – auf jedem Gerät, auf dem du angemeldet bist.') }}</x-slot:footer>
    </x-settings.section>
</div>
