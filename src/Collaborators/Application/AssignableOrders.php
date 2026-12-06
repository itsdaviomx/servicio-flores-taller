<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto hacia el módulo de órdenes: ¿existe la orden y sigue en el taller? */
interface AssignableOrders
{
    public function find(WorkOrderId $id): ?AssignableOrder;
}
