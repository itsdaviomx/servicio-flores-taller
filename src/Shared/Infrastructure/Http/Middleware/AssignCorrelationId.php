<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reutiliza el X-Correlation-Id del cliente si es un UUID válido o genera
 * uno; lo devuelve en la respuesta y lo agrega a cada línea de log de la
 * petición. Un valor inválido se descarta: nunca llega al log tal cual.
 */
final class AssignCorrelationId
{
    public const HEADER = 'X-Correlation-Id';

    public const ATTRIBUTE = 'correlation_id';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $received = $request->headers->get(self::HEADER);
        $correlationId = is_string($received) && Str::isUuid($received)
            ? strtolower($received)
            : Str::uuid7()->toString();

        $request->attributes->set(self::ATTRIBUTE, $correlationId);
        Log::withContext(['correlation_id' => $correlationId]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $correlationId);

        return $response;
    }
}
