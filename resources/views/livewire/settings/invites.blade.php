<div class="settings__inner">
    @include('livewire.settings.partials.outcome')

    <x-settings.section :title="__('Zugangscode')"
                        :description="__('Wer den Code kennt, legt sich auf der Anmeldeseite selbst ein Konto an.')">
        <x-settings.row :label="__('Aktueller Code')" x-data="copyButton">
            <code class="invite-code" x-ref="text">{{ $invite }}</code>
            <button type="button" class="button" x-on:click="copy()" x-text="copied ? @js(__('Kopiert')) : @js(__('Kopieren'))">{{ __('Kopieren') }}</button>
        </x-settings.row>

        <x-settings.row :label="__('Neuen Code vergeben')" :hint="__('Der alte Code gilt danach nicht mehr – schon angelegte Konten bleiben.')">
            <button type="button" class="button" wire:click="renewInviteCode"
                    wire:confirm="{{ __('Einen neuen Zugangscode vergeben? Der alte gilt dann nicht mehr.') }}">{{ __('Neuer Code') }}</button>
        </x-settings.row>
    </x-settings.section>

    <x-settings.section :title="__('Neue Konten')">
        <x-settings.row :label="__('Selbst angelegte Konten')"
                        :hint="$inviteRole === \App\Enums\InviteRole::Off ? __('Niemand kann sich selbst ein Konto anlegen – das geht nur unter Mitglieder.') : __('Wer sich mit dem Code anmeldet, wird :role, zunächst ohne KI.', ['role' => $inviteRole->role()?->label()])">
            <x-segmented :label="__('Selbst angelegte Konten')">
                @foreach (\App\Enums\InviteRole::cases() as $option)
                    <x-segmented.option :checked="$inviteRole === $option" wire:click="setInviteRole('{{ $option->value }}')">{{ $option->label() }}</x-segmented.option>
                @endforeach
            </x-segmented>
        </x-settings.row>
    </x-settings.section>
</div>
