<!doctype html>
<html lang="{{ app()->getLocale() }}" {{ $htmlAttributes }}>
<head>
    @include('layouts.head')

    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @livewireStyles
    @include('layouts.partials.brand-css')
</head>
<body>
    <div id="root">
        {{ $slot }}
    </div>

    @livewireScriptConfig
</body>
</html>
