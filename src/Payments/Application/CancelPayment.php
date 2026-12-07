<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentNotFound;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;

/**
 * Cancela, con motivo, la versión que se veía (If-Match). El pago sigue
 * visible en la orden, pero deja de contar en el saldo y en el reporte.
 */
final readonly class CancelPayment
{
    public function __construct(
        private PaymentRepository $payments,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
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

        $this->transaction->run(function () use ($payment, $reason): void {
            $this->payments->save($payment);
            $this->audit->record(PaymentAudit::entry($payment, AuditAction::Cancelled, [new AuditChange('reason', null, $reason)]));
        });
    }
}
