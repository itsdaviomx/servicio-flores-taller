<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure;

use Workshop\Payments\Application\PayableOrder;
use Workshop\Payments\Application\PayableOrders;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/** Adaptador: pregunta al módulo de órdenes por su puerto, no por sus tablas. */
final readonly class ModulePayableOrders implements PayableOrders
{
    public function __construct(private WorkOrderRepository $orders) {}

    public function find(WorkOrderId $id): ?PayableOrder
    {
        $order = $this->orders->find($id);

        return $order === null
            ? null
            : new PayableOrder($order->id(), $order->number()->toString(), $order->status() === WorkOrderStatus::Cancelled);
    }
}
