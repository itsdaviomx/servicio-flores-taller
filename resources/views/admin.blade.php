<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#ffffff">
        {{-- Nonce de la CSP para lo que inserta Vite (estilos en desarrollo, precargas). --}}
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">
        @php($appVersion = app(\App\Support\FrontendBuild::class)->version())
        @if ($appVersion !== null)
            <meta name="app-version" content="{{ $appVersion }}">
        @endif
        <title>{{ config('app.name') }}</title>

        {{-- Instalable en el iPad y el celular (docs/arquitectura.md, "PWA"). --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" type="image/png" sizes="192x192" href="/app-icons/icon-192.png">
        <link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ config('workshop.short_name') }}">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">

        @viteReactRefresh
        @vite('resources/js/admin/main.tsx')
    </head>
    <body>
        <div id="app"></div>
    </body>
</html>
