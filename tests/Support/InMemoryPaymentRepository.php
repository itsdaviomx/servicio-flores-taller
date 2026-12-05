<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Payments\Domain\Payment;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentRepository;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Doble en memoria de PaymentRepository, con el mismo control de versión
 * que la base: guardar sube la versión y rechaza una versión vieja.
 */
final class InMemoryPaymentRepository implements PaymentRepository
{
    /** @var array<string, Payment> */
    private array $payments = [];

    public function find(PaymentId $id): ?Payment
    {
        $payment = $this->payments[$id->toString()] ?? null;

        return $payment === null ? null : clone $payment;
    }

    public function save(Payment $payment): void
    {
        $key = $payment->id()->toString();
        $stored = $this->payments[$key] ?? null;

        if ($stored !== null && $stored->version() !== $payment->version()) {
            throw VersionConflict::on('El pago', $payment->version(), $stored->version());
        }

        $this->payments[$key] = Payment::restore(
            $payment->id(),
            $payment->workOrderId(),
            $payment->amount(),
            $payment->details(),
            $payment->cancelledAt(),
            $payment->cancellationReason(),
            $stored === null ? $payment->version() : $payment->version() + 1,
        );
    }

    public function stored(string $id): ?Payment
    {
        return $this->payments[$id] ?? null;
    }

    public function count(): int
    {
        return count($this->payments);
    }
}
