<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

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
 * Corrige fecha, forma de pago, anticipo, factura o notas de la versión que
 * se editó (If-Match). El monto no: ese pago se cancela y se registra otro.
 */
final readonly class PatchPayment
{
    public function __construct(
        private PaymentRepository $payments,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /** @param  array<string, mixed>  $changes  JSON Merge Patch */
    public function handle(PaymentId $id, int $expectedVersion, array $changes): void
    {
        $payment = $this->payments->find($id) ?? throw PaymentNotFound::withId($id);
        $payment->ensureVersion($expectedVersion);
        $payment->ensureActive();

        $today = $this->clock->today();
        $fields = new FieldParser;
        $details = PaymentDetailsInput::fromDetails($payment->details())->withChanges($changes)->parse($fields, $today);

        $fields->throwIfInvalid();
        assert($details !== null);

        $before = PaymentAudit::snapshot($payment);
        $payment->revise($details, $today);
        $diff = AuditChange::between($before, PaymentAudit::snapshot($payment));

        $this->transaction->run(function () use ($payment, $diff): void {
            $this->payments->save($payment);

            if ($diff !== []) {
                $this->audit->record(PaymentAudit::entry($payment, AuditAction::Updated, $diff));
            }
        });
    }
}
