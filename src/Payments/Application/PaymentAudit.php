<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\Payments\Domain\Payment;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditValue;

/** Qué anota la bitácora de un pago: todo lo que se puede corregir, y el monto. */
final class PaymentAudit
{
    /** @return array<string, string|null> */
    public static function snapshot(Payment $payment): array
    {
        $details = $payment->details();

        return [
            'amount' => AuditValue::money($payment->amount()),
            'paidOn' => AuditValue::date($details->paidOn),
            'method' => $details->method->value,
            'isDeposit' => AuditValue::flag($details->isDeposit),
            'invoiced' => AuditValue::flag($details->invoiced),
            'invoiceNumber' => $details->invoiceNumber,
            'notes' => $details->notes,
        ];
    }

    /** @param  list<AuditChange>  $changes */
    public static function entry(Payment $payment, AuditAction $action, array $changes): AuditEntry
    {
        return new AuditEntry(
            AuditEntity::Payment,
            $payment->id()->toString(),
            $action,
            $changes,
            subject: AuditValue::pesos($payment->amount()),
            workOrderId: $payment->workOrderId()->toString(),
        );
    }
}
