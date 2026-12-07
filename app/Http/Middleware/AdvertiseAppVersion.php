<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\FrontendBuild;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `X-App-Version` en cada respuesta de la API: la app interna la compara con
 * la versión con la que cargó para avisar que hay una nueva.
 */
final readonly class AdvertiseAppVersion
{
    public function __construct(private FrontendBuild $build) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api/*')) {
            return $response;
        }

        $version = $this->build->version();

        if ($version !== null) {
            $response->headers->set('X-App-Version', $version);
        }

        return $response;
    }
}
