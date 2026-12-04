<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Workshop\Shared\Infrastructure\Http\EntityTag;

/**
 * Escrituras con concurrencia optimista: sin If-Match → 428, antes de
 * validar el cuerpo (no tiene caso corregir datos de una versión vieja).
 */
final class RequireIfMatch
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        EntityTag::expectedVersion($request);

        return $next($request);
    }
}
