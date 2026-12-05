<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Por qué una orden está detenida. Se combina con la etapa: "en pintura,
 * esperando refacciones".
 */
enum HoldReason: string
{
    case Parts = 'parts';
    case Authorization = 'authorization';

    /** Vacío o null: sin espera. */
    public static function fromInput(?string $value): ?self
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            return null;
        }

        return self::tryFrom($value) ?? throw InvalidValue::because('Usa parts, authorization o null.');
    }

    public function label(): string
    {
        return match ($this) {
            self::Parts => 'Esperando refacciones',
            self::Authorization => 'Esperando autorización',
        };
    }
}
