<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    {{-- Search and role filter run in the browser (memberList in resources/js/components/member-list.ts). --}}
    <x-settings.section x-data="memberList" padded>
        <x-slot:title>{{ __('Konten') }} <span class="members__count">{{ $people->count() }}</span></x-slot:title>
        <x-slot:actions>
            <button type="button" @class(["pill-button members__new", "pill-button--quiet" => $creating]) wire:click="toggleCreate" aria-expanded="{{ $creating ? 'true' : 'false' }}">
                <x-icon :name="$creating ? 'close' : 'plus'" /> {{ $creating ? __('Abbrechen') : __('Neues Konto') }}
            </button>
        </x-slot:actions>

        @if ($creating)
            <form class="members__create" wire:submit="createAccount">
                <input class="field__input" wire:model="newAccount.name" maxlength="40" placeholder="{{ __('Name') }}" autocomplete="off" aria-label="{{ __('Name') }}" autofocus>
                <input class="field__input" type="password" wire:model="newAccount.password" placeholder="{{ __('Passwort (mindestens 8 Zeichen)') }}"
                       autocomplete="new-password" aria-label="{{ __('Passwort') }}">
                <x-segmented :label="__('Rolle')">
                    @foreach (\App\Enums\Role::cases() as $role)
                        <x-segmented.option :checked="$newAccount->role === $role->value" :title="$role->hint()"
                                            wire:click="$set('newAccount.role', '{{ $role->value }}')">{{ $role->label() }}</x-segmented.option>
                    @endforeach
                </x-segmented>
                <label class="checkbox-row">
                    <input type="checkbox" wire:model="newAccount.mayUseAi">
                    <span>{{ __('Darf KI nutzen') }}</span>
                </label>
                <div class="dialog__actions dialog__actions--flush">
                    <button type="submit" class="button button--primary">{{ __('Konto anlegen') }}</button>
                </div>
                <span class="field__hint">{{ __('Name und Passwort gibst du der Person selbst weiter; das Passwort kann sie danach ändern.') }}</span>
            </form>
        @endif

        @if ($people->count() > 5)
            <div class="members__tools">
                <label class="members__search">
                    <x-icon name="search" />
                    <input type="search" class="members__search-input" x-model="query" placeholder="{{ __('Konto suchen') }}" aria-label="{{ __('Konto suchen') }}">
                </label>
                <div class="segmented members__filter" role="radiogroup" aria-label="{{ __('Nach Rolle filtern') }}">
                    <button type="button" role="radio" class="segmented__option" x-bind:class="{ 'segmented__option--on': role === 'all' }"
                            x-bind:aria-checked="String(role === 'all')" x-on:click="role = 'all'">{{ __('Alle') }}</button>
                    @foreach (\App\Enums\Role::cases() as $option)
                        <button type="button" role="radio" class="segmented__option" x-bind:class="{ 'segmented__option--on': role === @js($option->value) }"
                                x-bind:aria-checked="String(role === @js($option->value))" x-on:click="role = @js($option->value)">
                            {{ $option->label() }} <span class="members__filter-count">{{ $roleCounts[$option->value] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <ul class="members__list">
            @foreach ($people as $person)
                @php($open = $edit->isEditing($person))
                <li class="member" wire:key="person-{{ $person->id }}" data-name="{{ $person->name }}" data-role="{{ $person->role->value }}"
                    x-show="shows($el)"
                    @class(['member--open' => $open])>
                    <button type="button" class="member__row" wire:click="editAccount({{ $person->id }})" aria-expanded="{{ $open ? 'true' : 'false' }}"
                            aria-label="{{ $open ? __('Konto :name schließen', ['name' => $person->name]) : __('Konto :name bearbeiten', ['name' => $person->name]) }}">
                        <span class="member__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($person->name, 0, 1)) }}</span>
                        <span class="member__name">
                            {{ $person->name }}@if ($person->id === $user->id) <span class="accounts__you">{{ __('(du)') }}</span>@endif
                        </span>
                        @if ($person->hasTwoFactor())
                            <span class="member__ai" title="{{ __('Zwei-Faktor-Anmeldung an') }}"><x-icon name="key" /></span>
                        @endif
                        @if ($person->mayUseAi())
                            <span class="member__ai" title="{{ __('Darf KI nutzen') }}"><x-icon name="sparkles" /></span>
                        @endif
                        <span class="member__role member__role--{{ $person->role->value }}">{{ $person->role->label() }}</span>
                        <x-icon name="chevronDown" class="member__chevron" />
                    </button>

                    @if ($open)
                        <div class="member__detail">
                            <form class="member__form" wire:submit="saveAccount">
                                <label class="member__field">
                                    <span class="field__label">{{ __('Name') }}</span>
                                    <input class="field__input" wire:model="edit.name" maxlength="40" aria-label="{{ __('Name') }}">
                                </label>
                                <label class="member__field">
                                    <span class="field__label">{{ __('Neues Passwort') }}</span>
                                    <input class="field__input" type="password" wire:model="edit.password" autocomplete="new-password"
                                           placeholder="{{ __('leer lassen = unverändert') }}" aria-label="{{ __('Neues Passwort') }}">
                                </label>
                                <button type="submit" class="button button--primary member__save">{{ __('Speichern') }}</button>
                            </form>

                            <x-segmented :label="__('Rolle von :name', ['name' => $person->name])">
                                @foreach (\App\Enums\Role::cases() as $role)
                                    <x-segmented.option :checked="$person->role === $role" :title="$role->hint()"
                                                        wire:click="setRole({{ $person->id }}, '{{ $role->value }}')"
                                                        :wire:confirm="$person->id === $user->id && $role !== \App\Enums\Role::Admin ? __('Dir selbst die Admin-Rechte nehmen? Konten, Schlüssel und Updates kann dann nur noch ein anderer Admin verwalten.') : null">{{ $role->label() }}</x-segmented.option>
                                @endforeach
                            </x-segmented>

                            <div class="member__footer">
                                <label class="checkbox-row">
                                    <input type="checkbox" @checked($person->mayUseAi()) @disabled($person->isAdmin())
                                           wire:change="setAi({{ $person->id }}, $event.target.checked)">
                                    <span>{{ __('Darf KI nutzen') }}</span>
                                    @if ($person->isAdmin())
                                        <span class="checkbox-row__hint">{{ __('Admins immer') }}</span>
                                    @endif
                                </label>
                                @if ($person->hasTwoFactor() && $person->id !== $user->id)
                                    <button type="button" class="text-button"
                                            wire:click="resetTwoFactor({{ $person->id }})"
                                            wire:confirm="{{ __('Die Zwei-Faktor-Anmeldung von „:name“ ausschalten? Dann reicht das Passwort, bis die Person sie neu einrichtet.', ['name' => $person->name]) }}">
                                        {{ __('Zwei-Faktor zurücksetzen') }}
                                    </button>
                                @endif
                                @unless ($person->id === $user->id)
                                    <button type="button" class="text-button member__remove"
                                            wire:click="removeAccount({{ $person->id }})"
                                            wire:confirm="{{ __('Das Konto „:name“ entfernen? Seine Notizen bleiben, nur die Anmeldung und der Posteingang gehen.', ['name' => $person->name]) }}">
                                        <x-icon name="trash" /> {{ __('Konto entfernen') }}
                                    </button>
                                @endunless
                            </div>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="members__empty" x-show="empty()" x-cloak>{{ __('Kein Konto passt zur Suche.') }}</p>
        <x-slot:footer>{{ __('Admin darf alles · User schreibt, verwaltet aber keine Konten, Schlüssel oder Updates · Leser liest nur. KI kostet Guthaben – deshalb lässt sie sich je Konto freigeben.') }}</x-slot:footer>
    </x-settings.section>
</div>
