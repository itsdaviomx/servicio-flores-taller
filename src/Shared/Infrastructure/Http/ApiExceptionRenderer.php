<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\DomainError;
use Workshop\Shared\Domain\InvalidState;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\NotFound;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Traduce cualquier excepción de una petición a /api a Problem Details.
 * Es el único lugar donde una excepción se convierte en código HTTP.
 * Nunca expone trazas, clases ni mensajes internos.
 */
final class ApiExceptionRenderer
{
    use DetectsLostConnections;

    public function render(Throwable $error, Request $request): JsonResponse
    {
        return $this->toProblem($error)->toResponse($request);
    }

    private function toProblem(Throwable $error): ProblemDetails
    {
        return match (true) {
            $error instanceof ValidationException => new ProblemDetails(
                422,
                'VALIDATION_FAILED',
                'La petición tiene datos inválidos',
                $this->countDetail(count($error->errors())),
                $this->normalizeErrors($error->errors()),
            ),
            $error instanceof InvalidInput => new ProblemDetails(
                422,
                'VALIDATION_FAILED',
                'La petición tiene datos inválidos',
                $this->countDetail(count($error->errors())),
                $error->errors(),
            ),
            $error instanceof InvalidQueryParameter => new ProblemDetails(
                400,
                'INVALID_PARAMETER',
                'Parámetro inválido',
                $error->getMessage(),
                [$error->parameter => [$error->getMessage()]],
            ),
            $error instanceof InvalidRequestBody => new ProblemDetails(
                $error->status,
                $error->errorCode,
                $error->status === 415 ? 'Tipo de contenido no admitido' : 'Petición mal formada',
                $error->getMessage(),
                headers: $error->acceptedTypes === [] ? [] : ['Accept' => implode(', ', $error->acceptedTypes)],
            ),
            $error instanceof PreconditionFailure => new ProblemDetails(
                $error->status,
                $error->errorCode,
                $error->status === 428 ? 'Falta la versión que se edita' : 'La versión no coincide',
                $error->getMessage(),
            ),
            $error instanceof IdempotencyFailure => new ProblemDetails(
                $error->status,
                $error->errorCode,
                $error->status === 400 ? 'Falta la clave de idempotencia' : 'Clave de idempotencia reutilizada',
                $error->getMessage(),
            ),
            $error instanceof VersionConflict => $this->fromDomain($error, 412, 'La versión no coincide'),
            $error instanceof NotFound => $this->fromDomain($error, 404, 'Recurso no encontrado'),
            $error instanceof InvalidState => $this->fromDomain($error, 409, 'La operación no aplica en el estado actual'),
            $error instanceof InvalidValue => $this->fromDomain($error, 422, 'La petición tiene datos inválidos'),
            $error instanceof DomainError => $this->fromDomain($error, 422, 'La operación no cumple las reglas del negocio'),
            $error instanceof AccessFailure => new ProblemDetails(401, $error->errorCode, $error->title, $error->getMessage()),
            $error instanceof AuthenticationException => new ProblemDetails(
                401,
                'UNAUTHENTICATED',
                'Inicia sesión para continuar',
            ),
            $error instanceof AccessDeniedHttpException => new ProblemDetails(
                403,
                'FORBIDDEN',
                'No tienes permiso para esta operación',
            ),
            $error instanceof NotFoundHttpException => new ProblemDetails(
                404,
                'NOT_FOUND',
                'Recurso no encontrado',
            ),
            $error instanceof MethodNotAllowedHttpException => new ProblemDetails(
                405,
                'METHOD_NOT_ALLOWED',
                'Método no permitido en esta ruta',
                headers: $this->stringHeaders($error->getHeaders()),
            ),
            $error instanceof NotAcceptableHttpException => new ProblemDetails(
                406,
                'NOT_ACCEPTABLE',
                'Formato de respuesta no disponible',
                $error->getMessage(),
            ),
            $error instanceof ThrottleRequestsException => new ProblemDetails(
                429,
                'TOO_MANY_REQUESTS',
                'Demasiadas peticiones; espera un momento',
                headers: $this->stringHeaders($error->getHeaders()),
            ),
            $error instanceof HttpExceptionInterface => $this->fromHttpStatus($error),
            $this->causedByLostConnection($error) => new ProblemDetails(
                503,
                'SERVICE_UNAVAILABLE',
                'El servicio no está disponible; intenta de nuevo en un momento',
            ),
            default => new ProblemDetails(
                500,
                'INTERNAL_ERROR',
                'Error inesperado',
                'Busca el correlationId en el log del servidor.',
            ),
        };
    }

    private function fromDomain(DomainError $error, int $status, string $title): ProblemDetails
    {
        return new ProblemDetails($status, $error->errorCode(), $title, $error->getMessage());
    }

    private function fromHttpStatus(HttpExceptionInterface $error): ProblemDetails
    {
        $status = $error->getStatusCode();

        [$code, $title] = match ($status) {
            // Más que post_max_size de PHP: el cuerpo ni siquiera llega a la validación.
            413 => ['PAYLOAD_TOO_LARGE', 'Lo que se envió pesa demasiado'],
            419 => ['CSRF_TOKEN_MISMATCH', 'La sesión expiró; recarga la página'],
            503 => ['SERVICE_UNAVAILABLE', 'El servicio no está disponible; intenta de nuevo en un momento'],
            default => ['HTTP_'.$status, 'La petición no se pudo completar'],
        };

        return new ProblemDetails($status, $code, $title, headers: $this->stringHeaders($error->getHeaders()));
    }

    private function countDetail(int $fields): string
    {
        return $fields === 1 ? '1 campo no cumple sus reglas.' : sprintf('%d campos no cumplen sus reglas.', $fields);
    }

    /**
     * @param  array<array-key, mixed>  $errors
     * @return array<string, list<string>>
     */
    private function normalizeErrors(array $errors): array
    {
        $normalized = [];

        foreach ($errors as $field => $messages) {
            $normalized[(string) $field] = is_array($messages)
                ? array_values(array_filter($messages, is_string(...)))
                : [];
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $headers
     * @return array<string, string>
     */
    private function stringHeaders(array $headers): array
    {
        $result = [];

        foreach ($headers as $name => $value) {
            if (is_scalar($value)) {
                $result[(string) $name] = (string) $value;
            }
        }

        return $result;
    }
}
