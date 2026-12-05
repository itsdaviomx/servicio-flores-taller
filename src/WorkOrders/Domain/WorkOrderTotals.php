<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

/**
 * Totales de la orden, siempre calculados aquí: subtotal = suma de
 * partidas; total = subtotal − descuento. Con IVA incluido.
 */
final readonly class WorkOrderTotals
{
    /** Tope de las columnas DECIMAL(10,2): 99,999,999.99. */
    public const MAX_CENTS = 9_999_999_999;

    public Money $total;

    public function __construct(public Money $subtotal, public Money $discount)
    {
        if ($discount->greaterThan($subtotal)) {
            throw InvalidValue::because(sprintf(
                'El descuento (%s) no puede ser mayor que el subtotal (%s).',
                $discount->toDecimal(),
                $subtotal->toDecimal(),
            ));
        }

        $this->total = $subtotal->subtract($discount);
    }

    /** @param  list<WorkOrderItem>  $items */
    public static function subtotalOf(array $items): Money
    {
        $subtotal = array_reduce($items, fn (Money $sum, WorkOrderItem $item): Money => $sum->add($item->amount), Money::zero());

        if ($subtotal->greaterThan(Money::fromCents(self::MAX_CENTS))) {
            throw InvalidValue::because('La suma de las partidas supera 99999999.99.');
        }

        return $subtotal;
    }

    public static function checkedAmount(Money $amount, string $label): Money
    {
        if ($amount->isNegative()) {
            throw InvalidValue::because(sprintf('%s no puede ser negativo.', ucfirst($label)));
        }

        if ($amount->greaterThan(Money::fromCents(self::MAX_CENTS))) {
            throw InvalidValue::because(sprintf('%s admite hasta 99999999.99.', ucfirst($label)));
        }

        return $amount;
    }
}
