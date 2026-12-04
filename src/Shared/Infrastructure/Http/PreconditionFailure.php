<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use RuntimeException;

/** Falta If-Match (428) o no es un ETag de la API (412). */
final class PreconditionFailure extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
    ) {
        parent::__construct($message);
    }

    public static function missing(): self
    {
        return new self(
            'Envía la cabecera If-Match con el ETag de la versión que editas, por ejemplo "v3".',
            428,
            'PRECONDITION_REQUIRED',
        );
    }

    public static function malformed(): self
    {
        return new self('If-Match debe ser un ETag de este recurso, por ejemplo "v3".', 412, 'PRECONDITION_FAILED');
    }
}
