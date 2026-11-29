{{-- The frame of the OAuth pages: like the sign-in, without the app around it. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" {{ $htmlAttributes->only(['data-base', 'data-brand-name', 'data-brand-accent', 'data-brand-logo']) }}>
<head>
    @include('layouts.head', ['title' => $title.' – Snowfox Notes'])
    @vite(['resources/css/app.css'])
    @include('layouts.partials.brand-css')
</head>
<body>
    <div id="root">
        <div class="signin">
            <div class="signin__card">
                <span class="dialog__icon app-icon" aria-hidden="true"></span>
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
