<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

use DomainException;

/**
 * Base de los errores de negocio. El código es estable y la capa HTTP lo
 * traduce a un Problem Details (RFC 9457) sin conocer cada excepción.
 */
abstract class DomainError extends DomainException
{
    abstract public function errorCode(): string;
}
