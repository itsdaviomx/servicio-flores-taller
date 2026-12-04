<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Respuestas JSON de la API: { "data": … }, sin escapar acentos ni barras. */
final class ApiJson
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public static function data(array $data, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** ISO-8601 con zona: 2026-12-04T10:30:00+00:00 */
    public static function dateTime(DateTimeInterface $value): string
    {
        return $value->format(DateTimeInterface::ATOM);
    }

    /**
     * `?include=a,b` validado contra una lista blanca. Cualquier otro
     * parámetro en la URL responde 400.
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    public static function includes(Request $request, array $allowed): array
    {
        foreach (array_keys($request->query()) as $name) {
            if ($name !== 'include') {
                throw new InvalidQueryParameter((string) $name, sprintf('El parámetro "%s" no existe en este endpoint.', $name));
            }
        }

        $raw = $request->query('include');

        if ($raw === null) {
            return [];
        }

        if (! is_string($raw) || $raw === '') {
            throw new InvalidQueryParameter('include', 'Usa la forma include=relacion.');
        }

        $includes = explode(',', $raw);

        foreach ($includes as $include) {
            if (! in_array($include, $allowed, true)) {
                throw new InvalidQueryParameter('include', sprintf(
                    'No se puede incluir "%s". Opciones: %s.',
                    $include,
                    $allowed === [] ? 'ninguna' : implode(', ', $allowed),
                ));
            }
        }

        return $includes;
    }
}
