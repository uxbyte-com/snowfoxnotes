{{-- The instance's own CSS (Einstellungen → Auftritt) – after the app's, so it wins. App\Settings\Branding keeps it inside this element. --}}
@if ($branding->css() !== null)
    <style id="brand-css">{!! $branding->css() !!}</style>
@endif
