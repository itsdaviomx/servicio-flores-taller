<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentDetails;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentMethod;
use Workshop\Payments\Domain\PaymentNotFound;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Adaptador: implementa PaymentRepository con Eloquent. La concurrencia
 * optimista se resuelve en la base (`UPDATE … WHERE version = leída`).
 */
final readonly class EloquentPaymentRepository implements PaymentRepository
{
    public function find(PaymentId $id): ?Payment
    {
        $record = PaymentRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function save(Payment $payment): void
    {
        $id = $payment->id()->toString();

        if (! PaymentRecord::query()->whereKey($id)->exists()) {
            $record = new PaymentRecord;
            $record->forceFill([
                'id' => $id,
                'work_order_id' => $payment->workOrderId()->toString(),
                'amount' => $payment->amount()->toDecimal(),
                'version' => $payment->version(),
                ...$this->columns($payment),
            ]);
            $record->save();

            return;
        }

        $updated = PaymentRecord::query()
            ->whereKey($id)
            ->where('version', $payment->version())
            ->update([...$this->columns($payment), 'version' => $payment->version() + 1]);

        if ($updated === 0) {
            $current = PaymentRecord::query()->find($id);

            throw $current === null
                ? PaymentNotFound::withId($payment->id())
                : VersionConflict::on('El pago', $payment->version(), $current->version);
        }
    }

    /** @return array<string, string|bool|CarbonImmutable|null> lo que puede cambiar después del alta */
    private function columns(Payment $payment): array
    {
        $details = $payment->details();
        $cancelledAt = $payment->cancelledAt();

        return [
            'paid_on' => $details->paidOn->toString(),
            'method' => $details->method->value,
            'is_deposit' => $details->isDeposit,
            'invoiced' => $details->invoiced,
            'invoice_number' => $details->invoiceNumber,
            'notes' => $details->notes,
            'cancelled_at' => $cancelledAt === null ? null : self::utc($cancelledAt),
            'cancellation_reason' => $payment->cancellationReason(),
        ];
    }

    /** La base guarda en UTC, como la aplicación. */
    private static function utc(DateTimeImmutable $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc();
    }

    private function toDomain(PaymentRecord $record): Payment
    {
        return Payment::restore(
            PaymentId::fromString($record->id),
            WorkOrderId::fromString($record->work_order_id),
            Money::fromDecimal($record->amount),
            new PaymentDetails(
                CalendarDate::fromString($record->paid_on),
                PaymentMethod::from($record->method),
                $record->is_deposit,
                $record->invoiced,
                $record->invoice_number,
                $record->notes,
            ),
            $record->cancelled_at?->toDateTimeImmutable(),
            $record->cancellation_reason,
            $record->version,
        );
    }
}
