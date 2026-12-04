<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use RuntimeException;

/**
 * Uno o varios campos de la entrada no cumplen las reglas del dominio.
 * Reúne todos los errores para que la persona los corrija de una vez.
 */
final class InvalidInput extends RuntimeException
{
    /** @param  array<string, list<string>>  $errors  campo => mensajes */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(sprintf('%d campo(s) no cumplen sus reglas.', count($errors)));
    }

    public static function forField(string $field, string $message): self
    {
        return new self([$field => [$message]]);
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}
