<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\FrontendBuild;
use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Content-Security-Policy de todo el subdominio (docs/arquitectura.md,
 * "Seguridad").
 *
 * - Páginas (app interna y portal): scripts, estilos, imágenes y conexiones
 *   solo del mismo origen; los `<script>` que pone `@vite` llevan un nonce
 *   nuevo en cada petición. Las imágenes también de `blob:`: las fotos de la
 *   captura en campo que siguen en el iPad (solo las crea la propia página).
 *   Sin `eval`, sin estilos ni scripts en línea, sin `<object>`, y nadie
 *   puede meter la app en un marco.
 * - API: JSON y archivos que no cargan nada (`default-src 'none'`).
 * - Desarrollo: con el servidor de Vite corriendo se permite su origen y su
 *   websocket (recarga en caliente). La página de error de Laravel en modo
 *   debug usa scripts en línea, así que esa respuesta va sin CSP; en
 *   producción el debug está apagado.
 */
final readonly class ApplyContentSecurityPolicy
{
    public function __construct(
        private Vite $vite,
        private FrontendBuild $build,
    ) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        // Antes de pintar la vista: `@vite` y el meta `csp-nonce` lo usan.
        $nonce = $this->vite->useCspNonce();
        $response = $next($request);

        if ($request->is('api/*')) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

            return $response;
        }

        if (Config::boolean('app.debug') && $response instanceof IlluminateResponse && $response->exception !== null) {
            return $response;
        }

        $response->headers->set('Content-Security-Policy', $this->pagePolicy($nonce));

        return $response;
    }

    private function pagePolicy(string $nonce): string
    {
        $vite = $this->build->devServerOrigin();
        $self = $vite === null ? "'self'" : "'self' {$vite}";
        $connect = $vite === null ? "'self'" : "'self' {$vite} ".preg_replace('/^http/', 'ws', $vite);

        $directives = [
            'default-src' => $self,
            'script-src' => "{$self} 'nonce-{$nonce}'",
            'style-src' => "{$self} 'nonce-{$nonce}'",
            'img-src' => "{$self} blob:",
            'connect-src' => $connect,
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'form-action' => "'self'",
            'frame-ancestors' => "'none'",
        ];

        return implode('; ', array_map(
            fn (string $directive, string $sources): string => "{$directive} {$sources}",
            array_keys($directives),
            $directives,
        ));
    }
}
