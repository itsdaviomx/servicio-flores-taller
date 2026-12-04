<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use RuntimeException;

/** El cuerpo de la petición no es JSON válido o no tiene el tipo esperado. */
final class InvalidRequestBody extends RuntimeException
{
    /** @param  list<string>  $acceptedTypes */
    private function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $acceptedTypes = [],
    ) {
        parent::__construct($message);
    }

    public static function malformed(): self
    {
        return new self(400, 'MALFORMED_REQUEST', 'El cuerpo debe ser un objeto JSON válido.');
    }

    /** @param  list<string>  $acceptedTypes */
    public static function unsupportedType(array $acceptedTypes): self
    {
        return new self(
            415,
            'UNSUPPORTED_MEDIA_TYPE',
            sprintf('Tipo de contenido no admitido. Usa %s.', implode(' o ', $acceptedTypes)),
            $acceptedTypes,
        );
    }
}
