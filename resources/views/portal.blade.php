<!DOCTYPE html>
<html lang="es-MX">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{-- Nonce de la CSP para lo que inserta Vite (estilos en desarrollo, precargas). --}}
        <meta property="csp-nonce" nonce="{{ Vite::cspNonce() }}">
        <title>{{ config('app.name') }}</title>
        @viteReactRefresh
        @vite('resources/js/portal/main.tsx')
    </head>
    <body class="bg-slate-50 text-slate-900">
        <div id="app"></div>
    </body>
</html>
