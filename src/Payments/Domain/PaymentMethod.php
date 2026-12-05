<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

use Workshop\Shared\Domain\InvalidValue;

/** Cómo pagó el cliente; la contadora lo necesita para conciliar. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Card = 'card';

    public static function fromInput(?string $value): self
    {
        if ($value === null || trim($value) === '') {
            throw InvalidValue::because('Falta la forma de pago.');
        }

        return self::tryFrom($value) ?? throw InvalidValue::because('Usa cash, transfer o card.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Transfer => 'Transferencia',
            self::Card => 'Tarjeta',
        };
    }
}
