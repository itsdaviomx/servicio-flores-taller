<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use RuntimeException;

/** Un parámetro de la URL (paginación, filtro, orden) no es válido. HTTP 400. */
final class InvalidQueryParameter extends RuntimeException
{
    public function __construct(public readonly string $parameter, string $message)
    {
        parent::__construct($message);
    }
}
