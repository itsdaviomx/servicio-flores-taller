<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Placas. Se guardan sin espacios ni guiones y en mayúsculas, para que
 * "tnm-12-34" y "TNM1234" se encuentren igual al buscar.
 */
final readonly class Plate
{
    private function __construct(private string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = mb_strtoupper(preg_replace('/[\s\-]/', '', $value) ?? '');

        if (preg_match('/^[A-Z0-9]{5,10}$/', $normalized) !== 1) {
            throw InvalidValue::because('Las placas llevan de 5 a 10 letras y números.');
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
