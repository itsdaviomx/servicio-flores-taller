<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use RuntimeException;

/**
 * Falta una credencial distinta de la sesión de la app (por ejemplo, el
 * link del portal). HTTP 401 con su propio código, para que la pantalla
 * sepa qué decirle a quien no tiene usuario.
 */
final class AccessFailure extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $title,
        string $detail,
    ) {
        parent::__construct($detail);
    }
}
