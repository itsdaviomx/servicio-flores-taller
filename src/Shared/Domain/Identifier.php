<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Identificador UUID tipado. Cada entidad tiene el suyo (CustomerId,
 * VehicleId…) para que el compilador impida mezclarlos.
 */
abstract readonly class Identifier
{
    private const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    final private function __construct(private string $value) {}

    public static function fromString(string $value): static
    {
        $normalized = strtolower($value);

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw InvalidValue::because(sprintf('"%s" no es un identificador válido.', $value));
        }

        return new static($normalized);
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $this->value === $other->value;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
