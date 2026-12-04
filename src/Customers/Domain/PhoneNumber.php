<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Teléfono mexicano de 10 dígitos. Acepta cómo lo escribe la gente
 * ("222 123 4567", "(222) 123-4567", "+52 222 123 4567") y lo guarda
 * siempre igual, para poder buscarlo y armar links de WhatsApp.
 */
final readonly class PhoneNumber
{
    private function __construct(private string $digits) {}

    public static function fromString(string $value): self
    {
        $digits = preg_replace('/[\s\-().]/', '', $value) ?? '';

        if (str_starts_with($digits, '+52')) {
            $digits = substr($digits, 3);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^\d{10}$/', $digits) !== 1) {
            throw InvalidValue::because('El teléfono debe tener 10 dígitos.');
        }

        return new self($digits);
    }

    public static function fromNullable(?string $value): ?self
    {
        return $value === null || trim($value) === '' ? null : self::fromString($value);
    }

    public function toString(): string
    {
        return $this->digits;
    }

    /** Formato internacional sin "+", el que pide wa.me. */
    public function international(): string
    {
        return '52'.$this->digits;
    }
}
