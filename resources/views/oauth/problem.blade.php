{{-- Something about an AI app's request is off – shown here, since it cannot be sent back. --}}
<x-oauth-page :title="__('Verbindung nicht möglich')">
    <h1 class="dialog__title">{{ __('Verbindung nicht möglich') }}</h1>
    <p class="dialog__text">{{ $message }}</p>
    <div class="dialog__actions">
        <a class="button" href="{{ route('home') }}">{{ __('Zu den Notizen') }}</a>
    </div>
</x-oauth-page>
