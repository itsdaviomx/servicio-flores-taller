<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\Text;

/**
 * Partida de una orden. Como en la cotización, copia descripción y precio:
 * al convertir se copian las partidas cotizadas y lo que se agregue durante
 * el trabajo no altera la cotización. Precios con IVA incluido.
 */
final readonly class WorkOrderItem
{
    public string $description;

    public Money $unitPrice;

    /** Precio × cantidad, redondeado al centavo. */
    public Money $amount;

    public function __construct(
        public ?ServiceId $serviceId,
        string $description,
        public Quantity $quantity,
        Money $unitPrice,
    ) {
        $this->description = self::description($description);
        $this->unitPrice = WorkOrderTotals::checkedAmount($unitPrice, 'el precio');

        $amount = $this->unitPrice->multiply($quantity);

        if ($amount->greaterThan(Money::fromCents(WorkOrderTotals::MAX_CENTS))) {
            throw InvalidValue::because('El importe (precio × cantidad) supera 99999999.99.');
        }

        $this->amount = $amount;
    }

    public static function description(?string $value): string
    {
        return Text::required($value, 255, 'la descripción');
    }

    /** Sin cantidad, 1. */
    public static function quantity(?string $value): Quantity
    {
        $quantity = $value === null ? '' : trim($value);

        return $quantity === '' ? Quantity::one() : Quantity::fromDecimal($quantity);
    }

    public static function unitPrice(?string $value): Money
    {
        $amount = $value === null ? '' : trim($value);

        if ($amount === '') {
            throw InvalidValue::because('Falta el precio.');
        }

        return WorkOrderTotals::checkedAmount(Money::fromDecimal($amount), 'el precio');
    }
}
