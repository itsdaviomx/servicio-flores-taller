<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\Text;

/**
 * Partida de una cotización. Copia descripción y precio (del catálogo o
 * capturados a mano): cambiar el catálogo no altera lo ya cotizado. El
 * servicio queda solo como referencia. Precios con IVA incluido.
 */
final readonly class QuoteItem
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
        $this->unitPrice = self::checkedPrice($unitPrice);

        $amount = $this->unitPrice->multiply($quantity);

        if ($amount->greaterThan(Money::fromCents(QuoteTotals::MAX_CENTS))) {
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

        return self::checkedPrice(Money::fromDecimal($amount));
    }

    public function equals(self $other): bool
    {
        $sameService = $this->serviceId === null
            ? $other->serviceId === null
            : $other->serviceId !== null && $this->serviceId->equals($other->serviceId);

        return $sameService
            && $this->description === $other->description
            && $this->quantity->hundredths() === $other->quantity->hundredths()
            && $this->unitPrice->equals($other->unitPrice);
    }

    private static function checkedPrice(Money $price): Money
    {
        if ($price->isNegative()) {
            throw InvalidValue::because('El precio no puede ser negativo.');
        }

        if ($price->greaterThan(Money::fromCents(QuoteTotals::MAX_CENTS))) {
            throw InvalidValue::because('El precio admite hasta 99999999.99.');
        }

        return $price;
    }
}
