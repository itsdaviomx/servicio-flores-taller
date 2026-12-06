<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Workshop\Shared\Infrastructure\Http\InvalidRequestBody;

/**
 * Para las subidas de archivos (fotos): en lugar de JSON, el POST debe ser
 * `multipart/form-data`. La ruta quita RequireJsonBody y pone este.
 */
final class RequireMultipartBody
{
    private const MULTIPART = 'multipart/form-data';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));

        if ($contentType !== self::MULTIPART) {
            throw InvalidRequestBody::unsupportedType([self::MULTIPART]);
        }

        return $next($request);
    }
}
