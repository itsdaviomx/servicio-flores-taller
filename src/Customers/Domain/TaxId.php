<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * RFC del SAT: 13 caracteres para persona física (4 letras) y 12 para
 * persona moral (3 letras), seguidos de la fecha AAMMDD y la homoclave.
 */
final readonly class TaxId
{
    private const PATTERN = '/^[A-ZÑ&]{3,4}\d{6}[A-Z\d]{3}$/u';

    private function __construct(private string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = mb_strtoupper(preg_replace('/[\s\-]/', '', $value) ?? '');

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            throw InvalidValue::because('El RFC no es válido: 12 o 13 caracteres, como XAXX010101000.');
        }

        return new self($normalized);
    }

    public static function fromNullable(?string $value): ?self
    {
        return $value === null || trim($value) === '' ? null : self::fromString($value);
    }

    public function isCompany(): bool
    {
        return mb_strlen($this->value) === 12;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
