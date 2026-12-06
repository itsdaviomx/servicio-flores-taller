<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure;

use Workshop\Collaborators\Application\AssignableOrder;
use Workshop\Collaborators\Application\AssignableOrders;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/** Adaptador: pregunta al módulo de órdenes por su puerto, no por sus tablas. */
final readonly class ModuleAssignableOrders implements AssignableOrders
{
    public function __construct(private WorkOrderRepository $orders) {}

    public function find(WorkOrderId $id): ?AssignableOrder
    {
        $order = $this->orders->find($id);

        return $order === null ? null : new AssignableOrder(
            $order->id(),
            $order->number()->toString(),
            $order->status()->isClosed(),
            $order->status()->label(),
        );
    }
}
