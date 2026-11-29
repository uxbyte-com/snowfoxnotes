    <meta charset="utf-8">
    {{-- No zooming the page: pinch gestures belong to PDFs and images, which zoom themselves. --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Pages name the product; an instance with a name of its own shows that instead (App\Settings\Branding). --}}
    <title>{{ $branding->title($title ?? null) }}</title>
    <meta name="description" content="{{ __('Own your notes – Ordner, Labels und Notizen auf deinem eigenen Server.') }}">

    @if ($branding->logoUrl() !== null)
        <link rel="icon" href="{{ $branding->logoUrl() }}">
        <link rel="apple-touch-icon" href="{{ $branding->logoUrl() }}">
    @else
        <link rel="icon" type="image/svg+xml" href="{{ \App\Support\AppIcons::asset('favicon.svg') }}">
        <link rel="apple-touch-icon" href="{{ \App\Support\AppIcons::asset('apple-touch-icon.png') }}">
    @endif
    <link rel="manifest" href="{{ \App\Support\AppIcons::manifest() }}">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $branding->name() }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#ffffff">
    <meta name="color-scheme" content="light dark">

    @include('layouts.partials.theme-boot')
