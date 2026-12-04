<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Número de serie (VIN): 17 caracteres. Nunca lleva I, O ni Q para no
 * confundirse con 1 y 0.
 */
final readonly class Vin
{
    private function __construct(private string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = mb_strtoupper(preg_replace('/\s/', '', $value) ?? '');

        if (preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $normalized) !== 1) {
            throw InvalidValue::because('El número de serie (VIN) tiene 17 caracteres, sin I, O ni Q.');
        }

        return new self($normalized);
    }

    public static function fromNullable(?string $value): ?self
    {
        return $value === null || trim($value) === '' ? null : self::fromString($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
