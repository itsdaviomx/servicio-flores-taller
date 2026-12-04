<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Text;

/**
 * Condiciones de la cotización: fecha, vigencia, descuento (monto con IVA)
 * y notas. Las notas las ve el cliente; las internas, nunca.
 */
final readonly class QuoteTerms
{
    public Money $discount;

    public ?string $notes;

    public ?string $internalNotes;

    public function __construct(
        public CalendarDate $issuedOn,
        public ?CalendarDate $validUntil = null,
        ?Money $discount = null,
        ?string $notes = null,
        ?string $internalNotes = null,
    ) {
        if ($validUntil !== null && $validUntil->isBefore($issuedOn)) {
            throw InvalidValue::because('La vigencia no puede ser anterior a la fecha de la cotización.');
        }

        $this->discount = self::checkedDiscount($discount ?? Money::zero());
        $this->notes = self::notes($notes);
        $this->internalNotes = self::internalNotes($internalNotes);
    }

    public static function issuedOn(?string $value): CalendarDate
    {
        $date = $value === null ? '' : trim($value);

        return $date === '' ? throw InvalidValue::because('Falta la fecha.') : CalendarDate::fromString($date);
    }

    public static function validUntil(?string $value): ?CalendarDate
    {
        $date = $value === null ? '' : trim($value);

        return $date === '' ? null : CalendarDate::fromString($date);
    }

    /** Sin descuento, 0. */
    public static function discount(?string $value): Money
    {
        $amount = $value === null ? '' : trim($value);

        return $amount === '' ? Money::zero() : self::checkedDiscount(Money::fromDecimal($amount));
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las notas');
    }

    public static function internalNotes(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las notas internas');
    }

    public function equals(self $other): bool
    {
        $sameValidity = $this->validUntil === null
            ? $other->validUntil === null
            : $other->validUntil !== null && $this->validUntil->equals($other->validUntil);

        return $this->issuedOn->equals($other->issuedOn)
            && $sameValidity
            && $this->discount->equals($other->discount)
            && $this->notes === $other->notes
            && $this->internalNotes === $other->internalNotes;
    }

    private static function checkedDiscount(Money $discount): Money
    {
        if ($discount->isNegative()) {
            throw InvalidValue::because('El descuento no puede ser negativo.');
        }

        if ($discount->greaterThan(Money::fromCents(QuoteTotals::MAX_CENTS))) {
            throw InvalidValue::because('El descuento admite hasta 99999999.99.');
        }

        return $discount;
    }
}
