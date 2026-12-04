<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;

final readonly class EmailAddress
{
    private const MAX_LENGTH = 150;

    private function __construct(private string $value) {}

    public static function fromString(string $value): self
    {
        $normalized = mb_strtolower(trim($value));

        if (mb_strlen($normalized) > self::MAX_LENGTH || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw InvalidValue::because('El correo no es válido.');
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
