<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Text;

/**
 * Lo que se anota al recibir el carro (kilometraje, gasolina, daños que ya
 * traía, pertenencias), la entrega estimada, el descuento y las notas del
 * taller. La entrega estimada es lo único que verá el cliente.
 */
final readonly class WorkOrderDetails
{
    public const MAX_MILEAGE = 9_999_999;

    public ?int $mileage;

    public ?int $fuelEighths;

    public ?string $existingDamage;

    public ?string $belongings;

    public ?string $notes;

    public Money $discount;

    public function __construct(
        public ?CalendarDate $promisedOn = null,
        ?int $mileage = null,
        ?int $fuelEighths = null,
        ?string $existingDamage = null,
        ?string $belongings = null,
        ?string $notes = null,
        ?Money $discount = null,
    ) {
        $this->mileage = self::mileage($mileage);
        $this->fuelEighths = self::fuelEighths($fuelEighths);
        $this->existingDamage = self::existingDamage($existingDamage);
        $this->belongings = self::belongings($belongings);
        $this->notes = self::notes($notes);
        $this->discount = WorkOrderTotals::checkedAmount($discount ?? Money::zero(), 'el descuento');
    }

    public static function promisedOn(?string $value): ?CalendarDate
    {
        $date = $value === null ? '' : trim($value);

        return $date === '' ? null : CalendarDate::fromString($date);
    }

    public static function mileage(?int $value): ?int
    {
        if ($value !== null && ($value < 0 || $value > self::MAX_MILEAGE)) {
            throw InvalidValue::because(sprintf('El kilometraje va de 0 a %d.', self::MAX_MILEAGE));
        }

        return $value;
    }

    /** Gasolina en octavos del tanque: 0 vacío, 4 medio, 8 lleno. */
    public static function fuelEighths(?int $value): ?int
    {
        if ($value !== null && ($value < 0 || $value > 8)) {
            throw InvalidValue::because('La gasolina va en octavos: de 0 (vacío) a 8 (lleno).');
        }

        return $value;
    }

    public static function existingDamage(?string $value): ?string
    {
        return Text::optional($value, 2000, 'los daños previos');
    }

    public static function belongings(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las pertenencias');
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las notas');
    }

    /** Sin descuento, 0. */
    public static function discount(?string $value): Money
    {
        $amount = $value === null ? '' : trim($value);

        return $amount === '' ? Money::zero() : WorkOrderTotals::checkedAmount(Money::fromDecimal($amount), 'el descuento');
    }

    /** Las mismas anotaciones con otro descuento (al convertir, el de la cotización). */
    public function withDiscount(Money $discount): self
    {
        return new self($this->promisedOn, $this->mileage, $this->fuelEighths, $this->existingDamage, $this->belongings, $this->notes, $discount);
    }
}
