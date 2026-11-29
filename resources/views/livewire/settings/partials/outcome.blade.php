@if ($message)
    <p class="dialog__text settings__message">
        <x-icon name="info" class="settings__message-icon" /> {{ $message }}
    </p>
@endif
@if ($problem)
    <p class="dialog__text settings__problem" role="alert">
        <x-icon name="info" class="settings__message-icon" /> {{ $problem }}
    </p>
@endif
