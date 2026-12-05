<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto hacia el módulo de órdenes: ¿existe la orden y puede recibir pagos? */
interface PayableOrders
{
    public function find(WorkOrderId $id): ?PayableOrder;
}
