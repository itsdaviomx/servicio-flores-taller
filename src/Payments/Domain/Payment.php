<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

use DateTimeImmutable;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Text;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Dinero que el cliente dio para una orden: anticipo, abono o liquidación.
 *
 * El monto no se edita: un pago mal capturado se cancela (con motivo) y se
 * registra otro, así el saldo siempre tiene historia. Un pago cancelado
 * sigue visible en la orden, pero ya no cuenta ni cambia.
 */
final class Payment
{
    /** Lo que cabe en DECIMAL(10,2). */
    public const MAX_CENTS = 9_999_999_999;

    public const CANCELLATION_REASON_MAX = 255;

    private function __construct(
        private readonly PaymentId $id,
        private readonly WorkOrderId $workOrderId,
        private readonly Money $amount,
        private PaymentDetails $details,
        private ?DateTimeImmutable $cancelledAt,
        private ?string $cancellationReason,
        private readonly int $version,
    ) {}

    public static function record(PaymentId $id, WorkOrderId $workOrderId, Money $amount, PaymentDetails $details, CalendarDate $today): self
    {
        self::checkAmount($amount);
        PaymentDetails::checkPaidOn($details->paidOn, $today);

        return new self($id, $workOrderId, $amount, $details, null, null, 1);
    }

    /** Reconstruye un pago guardado; no vuelve a validar. */
    public static function restore(
        PaymentId $id,
        WorkOrderId $workOrderId,
        Money $amount,
        PaymentDetails $details,
        ?DateTimeImmutable $cancelledAt,
        ?string $cancellationReason,
        int $version,
    ): self {
        return new self($id, $workOrderId, $amount, $details, $cancelledAt, $cancellationReason, $version);
    }

    /** El monto capturado: obligatorio, mayor que 0 y dentro de lo que se guarda. */
    public static function parseAmount(?string $value): Money
    {
        if ($value === null || trim($value) === '') {
            throw InvalidValue::because('Falta el monto.');
        }

        $amount = Money::fromDecimal(trim($value));
        self::checkAmount($amount);

        return $amount;
    }

    public static function parseCancellationReason(?string $value): string
    {
        return Text::optional($value, self::CANCELLATION_REASON_MAX, 'el motivo')
            ?? throw InvalidValue::because('Escribe por qué se cancela el pago.');
    }

    public function revise(PaymentDetails $details, CalendarDate $today): void
    {
        $this->ensureActive();
        PaymentDetails::checkPaidOn($details->paidOn, $today);

        $this->details = $details;
    }

    public function cancel(string $reason, DateTimeImmutable $at): void
    {
        $this->ensureActive();

        $this->cancellationReason = self::parseCancellationReason($reason);
        $this->cancelledAt = $at;
    }

    public function ensureActive(): void
    {
        if ($this->cancelledAt !== null) {
            throw PaymentConflict::cancelled();
        }
    }

    public function ensureVersion(int $expected): void
    {
        if ($expected !== $this->version) {
            throw VersionConflict::on('El pago', $expected, $this->version);
        }
    }

    public function id(): PaymentId
    {
        return $this->id;
    }

    public function workOrderId(): WorkOrderId
    {
        return $this->workOrderId;
    }

    public function amount(): Money
    {
        return $this->amount;
    }

    public function details(): PaymentDetails
    {
        return $this->details;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function cancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function version(): int
    {
        return $this->version;
    }

    private static function checkAmount(Money $amount): void
    {
        if ($amount->isNegative() || $amount->isZero()) {
            throw InvalidValue::because('El monto debe ser mayor que 0.');
        }

        if ($amount->cents() > self::MAX_CENTS) {
            throw InvalidValue::because('Máximo $99,999,999.99 por pago.');
        }
    }
}
