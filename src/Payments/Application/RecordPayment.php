<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentConflict;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\IdGenerator;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Anticipo, abono o liquidación de una orden. Una orden entregada sigue
 * recibiendo pagos (se fue a crédito); una cancelada, no. Pagar de más se
 * permite: el saldo queda negativo y se ve.
 */
final readonly class RecordPayment
{
    public function __construct(
        private PayableOrders $orders,
        private PaymentRepository $payments,
        private IdGenerator $ids,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(WorkOrderId $orderId, PaymentInput $input): PaymentId
    {
        $order = $this->orders->find($orderId) ?? throw WorkOrderNotFound::withId($orderId);

        if ($order->cancelled) {
            throw PaymentConflict::orderCancelled($order->number);
        }

        $today = $this->clock->today();
        $fields = new FieldParser;
        $amount = $fields->parse('amount', fn () => Payment::parseAmount($input->amount));
        $details = $input->details->orPaidOn($today)->parse($fields, $today);

        $fields->throwIfInvalid();
        assert($amount !== null && $details !== null);

        $id = PaymentId::fromString($this->ids->next());
        $payment = Payment::record($id, $orderId, $amount, $details, $today);

        $this->transaction->run(function () use ($payment): void {
            $this->payments->save($payment);
            $this->audit->record(PaymentAudit::entry($payment, AuditAction::Created, AuditChange::initial(PaymentAudit::snapshot($payment))));
        });

        return $id;
    }
}
