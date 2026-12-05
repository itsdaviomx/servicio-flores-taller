<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentNotFound;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;

/**
 * Cancela, con motivo, la versión que se veía (If-Match). El pago sigue
 * visible en la orden, pero deja de contar en el saldo y en el reporte.
 */
final readonly class CancelPayment
{
    public function __construct(
        private PaymentRepository $payments,
        private Clock $clock,
    ) {}

    public function handle(PaymentId $id, int $expectedVersion, ?string $reason): void
    {
        $payment = $this->payments->find($id) ?? throw PaymentNotFound::withId($id);
        $payment->ensureVersion($expectedVersion);
        $payment->ensureActive();

        $fields = new FieldParser;
        $reason = $fields->parse('reason', fn (): string => Payment::parseCancellationReason($reason));

        $fields->throwIfInvalid();
        assert($reason !== null);

        $payment->cancel($reason, $this->clock->now());
        $this->payments->save($payment);
    }
}
