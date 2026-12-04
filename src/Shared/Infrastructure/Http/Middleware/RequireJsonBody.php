<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Workshop\Shared\Infrastructure\Http\InvalidRequestBody;

/**
 * Contrato del cuerpo en escrituras de la API:
 * - POST y PUT: `application/json`.
 * - PATCH: `application/merge-patch+json` (RFC 7396).
 * - El cuerpo debe ser un objeto JSON; un arreglo o JSON roto se rechaza
 *   antes de llegar a la validación.
 */
final class RequireJsonBody
{
    private const MERGE_PATCH = 'application/merge-patch+json';

    private const JSON = 'application/json';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            return $next($request);
        }

        $expected = $request->isMethod('PATCH') ? self::MERGE_PATCH : self::JSON;
        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));

        if ($contentType !== $expected) {
            throw InvalidRequestBody::unsupportedType([$expected]);
        }

        $body = $request->getContent();
        $decoded = json_decode($body === '' ? '{}' : $body, flags: JSON_OBJECT_AS_ARRAY);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded) || array_is_list($decoded) && $decoded !== []) {
            throw InvalidRequestBody::malformed();
        }

        return $next($request);
    }
}
