<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Un valor no cumple una regla del dominio (formato, longitud, rango).
 * El mensaje está pensado para mostrarse a la persona que capturó el dato.
 */
final class InvalidValue extends DomainError
{
    public static function because(string $message): self
    {
        return new self($message);
    }

    public static function money(string $value): self
    {
        return new self(sprintf('"%s" no es un importe válido: usa hasta 10 enteros y 2 decimales.', $value));
    }

    public static function quantity(string $value): self
    {
        return new self(sprintf('"%s" no es una cantidad válida: debe ser mayor que 0, con hasta 2 decimales.', $value));
    }

    public function errorCode(): string
    {
        return 'INVALID_VALUE';
    }
}
