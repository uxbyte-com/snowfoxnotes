{{-- Imprint and privacy policy of this instance (Einstellungen → Auftritt) – on every page someone sees before signing in. --}}
@if ($branding->imprintUrl() !== null || $branding->privacyUrl() !== null)
    <nav class="legal-links" aria-label="{{ __('Rechtliches') }}">
        @if ($branding->imprintUrl() !== null)
            <a href="{{ $branding->imprintUrl() }}" target="_blank" rel="noopener noreferrer">{{ __('Impressum') }}</a>
        @endif
        @if ($branding->privacyUrl() !== null)
            <a href="{{ $branding->privacyUrl() }}" target="_blank" rel="noopener noreferrer">{{ __('Datenschutz') }}</a>
        @endif
    </nav>
@endif
