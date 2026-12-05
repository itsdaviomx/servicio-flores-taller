<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Payments\Application\PayableOrder;
use Workshop\Payments\Application\PayableOrders;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Órdenes que pueden (o no) recibir pagos, para los casos de uso de pagos. */
final class FakePayableOrders implements PayableOrders
{
    /** @param  array<string, PayableOrder>  $orders */
    public function __construct(public array $orders = []) {}

    public function add(string $id, string $number, bool $cancelled = false): self
    {
        $this->orders[$id] = new PayableOrder(WorkOrderId::fromString($id), $number, $cancelled);

        return $this;
    }

    public function find(WorkOrderId $id): ?PayableOrder
    {
        return $this->orders[$id->toString()] ?? null;
    }
}
