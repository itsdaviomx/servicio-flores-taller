<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

/**
 * Totales de la cotización, siempre calculados aquí (el cliente nunca los
 * envía): subtotal = suma de partidas; total = subtotal − descuento.
 */
final readonly class QuoteTotals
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

    /** @param  list<QuoteItem>  $items */
    public static function subtotalOf(array $items): Money
    {
        $subtotal = array_reduce($items, fn (Money $sum, QuoteItem $item): Money => $sum->add($item->amount), Money::zero());

        if ($subtotal->greaterThan(Money::fromCents(self::MAX_CENTS))) {
            throw InvalidValue::because('La suma de las partidas supera 99999999.99.');
        }

        return $subtotal;
    }
}
