<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use DateTimeImmutable;

/**
 * Pago para mostrar, con el folio de su orden y cómo queda la cuenta de la
 * orden después de todos sus pagos vigentes.
 */
final readonly class PaymentView
{
    public function __construct(
        public string $id,
        public string $workOrderId,
        public string $workOrderNumber,
        public string $orderTotal,
        public string $orderPaid,
        public string $orderBalance,
        public string $amount,
        public string $paidOn,
        public string $method,
        public bool $isDeposit,
        public bool $invoiced,
        public ?string $invoiceNumber,
        public ?string $notes,
        public ?DateTimeImmutable $cancelledAt,
        public ?string $cancellationReason,
        public int $version,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
