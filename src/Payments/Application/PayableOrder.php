<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Lo que pagos necesita saber de una orden para recibir dinero en ella. */
final readonly class PayableOrder
{
    public function __construct(
        public WorkOrderId $id,
        public string $number,
        public bool $cancelled,
    ) {}
}
