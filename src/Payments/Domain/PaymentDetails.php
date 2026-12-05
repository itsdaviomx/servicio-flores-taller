<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;

/**
 * Lo que se puede corregir de un pago sin cancelarlo: todo menos el monto.
 * El folio de la factura solo existe si el pago se facturó.
 */
final readonly class PaymentDetails
{
    public const INVOICE_NUMBER_MAX = 40;

    public const NOTES_MAX = 255;

    public function __construct(
        public CalendarDate $paidOn,
        public PaymentMethod $method,
        public bool $isDeposit = false,
        public bool $invoiced = false,
        public ?string $invoiceNumber = null,
        public ?string $notes = null,
    ) {
        self::checkInvoice($invoiced, $invoiceNumber);
    }

    public static function invoiceNumber(?string $value): ?string
    {
        return Text::optional($value, self::INVOICE_NUMBER_MAX, 'el folio de la factura');
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, self::NOTES_MAX, 'las notas');
    }

    public static function checkInvoice(bool $invoiced, ?string $invoiceNumber): void
    {
        if ($invoiceNumber !== null && ! $invoiced) {
            throw InvalidValue::because('Un pago sin facturar no lleva folio de factura: márcalo como facturado o quita el folio.');
        }
    }

    /** Un pago puede registrarse después de recibirse, nunca antes. */
    public static function checkPaidOn(CalendarDate $paidOn, CalendarDate $today): void
    {
        if ($today->isBefore($paidOn)) {
            throw InvalidValue::because('La fecha del pago no puede ser futura.');
        }
    }
}
