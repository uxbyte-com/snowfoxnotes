{{--
    An AI app asks for access (App\Http\Controllers\OAuthController). The app's
    name is its own claim – the address it returns to is shown beside it, so a
    look-alike gives itself away.
--}}
<x-oauth-page :title="__('Zugriff erlauben')">
    <h1 class="dialog__title">{{ __('„:name“ möchte auf deine Notizen zugreifen', ['name' => $client->name]) }}</h1>
    <p class="dialog__text">
        {!! __('Angemeldet als :name. Die App sieht dann alle Notizen dieser Instanz und arbeitet mit den Rechten deines Kontos. Danach geht es zurück zu :host.', ['name' => '<strong>'.e($user->name).'</strong>', 'host' => '<strong>'.e($host).'</strong>']) !!}
    </p>

    <form method="POST" action="{{ route('oauth.decide') }}" class="oauth-form">
        @csrf
        {{-- Which request this answers – several may be open in one browser. --}}
        <input type="hidden" name="request" value="{{ $request }}">
        @if ($user->canWrite())
            <fieldset class="oauth-choice">
                <legend class="visually-hidden">{{ __('Was die App darf') }}</legend>
                <label class="oauth-choice__option">
                    <input type="radio" name="access" value="read" @checked(! $wantsWrite)>
                    <span>
                        <span class="oauth-choice__label">{{ __('Nur lesen') }}</span>
                        <span class="oauth-choice__hint">{{ __('Suchen und Notizen, Ordner und PDFs lesen.') }}</span>
                    </span>
                </label>
                <label class="oauth-choice__option">
                    <input type="radio" name="access" value="write" @checked($wantsWrite)>
                    <span>
                        <span class="oauth-choice__label">{{ __('Lesen und ändern') }}</span>
                        <span class="oauth-choice__hint">{{ __('Auch anlegen, bearbeiten, verschieben und in den Papierkorb legen.') }}</span>
                    </span>
                </label>
            </fieldset>
        @else
            <input type="hidden" name="access" value="read">
            <p class="dialog__text">{{ __('Dein Konto darf nur lesen – das gilt auch für die App.') }}</p>
        @endif

        <div class="dialog__actions">
            <button type="submit" name="decision" value="deny" class="button">{{ __('Ablehnen') }}</button>
            <button type="submit" name="decision" value="allow" class="button button--primary">{{ __('Erlauben') }}</button>
        </div>
    </form>

    <p class="field__hint oauth-note">{{ __('Du trennst die Verbindung jederzeit unter Einstellungen → Verbindungen.') }}</p>
</x-oauth-page>
