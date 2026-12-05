<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentConflict;
use Workshop\Payments\Domain\PaymentDetails;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentMethod;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

function paymentDay(string $date = '2026-12-05'): CalendarDate
{
    return CalendarDate::fromString($date);
}

function cashDetails(string $paidOn = '2026-12-05', bool $invoiced = false, ?string $invoiceNumber = null): PaymentDetails
{
    return new PaymentDetails(paymentDay($paidOn), PaymentMethod::Cash, isDeposit: true, invoiced: $invoiced, invoiceNumber: $invoiceNumber);
}

function recordedPayment(string $amount = '1500.00', ?PaymentDetails $details = null): Payment
{
    return Payment::record(
        PaymentId::fromString(Ids::PAYMENT),
        WorkOrderId::fromString(Ids::ORDER),
        Money::fromDecimal($amount),
        $details ?? cashDetails(),
        paymentDay(),
    );
}

it('registra un pago en su primera versión', function () {
    $payment = recordedPayment();

    expect($payment->amount()->toDecimal())->toBe('1500.00')
        ->and($payment->details()->method)->toBe(PaymentMethod::Cash)
        ->and($payment->details()->isDeposit)->toBeTrue()
        ->and($payment->cancelledAt())->toBeNull()
        ->and($payment->version())->toBe(1);
});

it('lee el monto capturado', function (string $input, string $expected) {
    expect(Payment::parseAmount($input)->toDecimal())->toBe($expected);
})->with([
    ['1500', '1500.00'],
    [' 250.5 ', '250.50'],
    ['0.01', '0.01'],
    ['99999999.99', '99999999.99'],
]);

it('rechaza montos vacíos, en cero, negativos o demasiado grandes', function (?string $input, string $message) {
    expect(fn () => Payment::parseAmount($input))->toThrow(InvalidValue::class, $message);
})->with([
    [null, 'Falta el monto.'],
    ['  ', 'Falta el monto.'],
    ['0', 'El monto debe ser mayor que 0.'],
    ['-100', 'El monto debe ser mayor que 0.'],
    ['100000000.00', 'Máximo $99,999,999.99 por pago.'],
    ['1,500', 'no es un importe válido'],
]);

it('no acepta pagos con fecha futura, sí atrasados', function () {
    expect(fn () => recordedPayment(details: cashDetails('2026-12-06')))
        ->toThrow(InvalidValue::class, 'La fecha del pago no puede ser futura.');

    expect(recordedPayment(details: cashDetails('2026-11-28'))->details()->paidOn->toString())->toBe('2026-11-28');
});

it('solo guarda folio de factura si el pago se facturó', function () {
    expect(fn () => cashDetails(invoiceNumber: 'A-1234'))->toThrow(InvalidValue::class, 'Un pago sin facturar no lleva folio');

    expect(cashDetails(invoiced: true, invoiceNumber: 'A-1234')->invoiceNumber)->toBe('A-1234')
        ->and(cashDetails(invoiced: true)->invoiceNumber)->toBeNull()
        ->and(PaymentDetails::invoiceNumber('  '))->toBeNull()
        ->and(fn () => PaymentDetails::invoiceNumber(str_repeat('9', 41)))->toThrow(InvalidValue::class, 'Máximo 40 caracteres en el folio de la factura.');
});

it('corrige todo menos el monto mientras no esté cancelado', function () {
    $payment = recordedPayment();
    $payment->revise(new PaymentDetails(paymentDay('2026-12-04'), PaymentMethod::Transfer, invoiced: true, invoiceNumber: 'F-88'), paymentDay());

    expect($payment->details()->method)->toBe(PaymentMethod::Transfer)
        ->and($payment->details()->invoiceNumber)->toBe('F-88')
        ->and($payment->amount()->toDecimal())->toBe('1500.00');

    expect(fn () => $payment->revise(cashDetails('2026-12-07'), paymentDay()))->toThrow(InvalidValue::class, 'futura');
});

it('se cancela una vez, con motivo, y después ya no cambia', function () {
    $payment = recordedPayment();
    $at = new DateTimeImmutable('2026-12-05 18:00:00');

    expect(fn () => $payment->cancel('  ', $at))->toThrow(InvalidValue::class, 'Escribe por qué se cancela el pago.');

    $payment->cancel(' Se capturó dos veces ', $at);

    expect($payment->cancelledAt())->toBe($at)
        ->and($payment->cancellationReason())->toBe('Se capturó dos veces')
        ->and(fn () => $payment->cancel('Otra vez', $at))->toThrow(PaymentConflict::class, 'ya está cancelado')
        ->and(fn () => $payment->revise(cashDetails(), paymentDay()))->toThrow(PaymentConflict::class);
});

it('exige la versión que se editó', function () {
    $payment = recordedPayment();
    $payment->ensureVersion(1);

    expect(fn () => $payment->ensureVersion(2))->toThrow(VersionConflict::class, 'El pago cambió mientras lo editabas (tenías la versión 2; ahora es la 1).');
});

it('pide forma de pago conocida', function (?string $input, string $message) {
    expect(fn () => PaymentMethod::fromInput($input))->toThrow(InvalidValue::class, $message);
})->with([
    [null, 'Falta la forma de pago.'],
    ['', 'Falta la forma de pago.'],
    ['cheque', 'Usa cash, transfer o card.'],
]);
