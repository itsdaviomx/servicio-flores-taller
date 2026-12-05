<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

use Workshop\Shared\Domain\InvalidState;

/** El pago o su orden no admiten la operación. HTTP 409. */
final class PaymentConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Un pago cancelado queda como historia: ya no cambia. */
    public static function cancelled(): self
    {
        return new self('Este pago ya está cancelado; no se puede cambiar.', 'PAYMENT_CANCELLED');
    }

    public static function orderCancelled(string $orderNumber): self
    {
        return new self(sprintf('La orden %s está cancelada; no recibe pagos.', $orderNumber), 'WORK_ORDER_CANCELLED');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
