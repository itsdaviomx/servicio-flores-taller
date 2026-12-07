<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;

/** Puerto hacia el módulo de órdenes: ¿el cliente tiene trabajos en el taller? */
interface OpenWorkOrders
{
    /**
     * Órdenes abiertas a nombre del cliente o de alguno de sus vehículos
     * (uno que compró con una orden abierta a nombre del dueño anterior).
     */
    public function countForCustomer(CustomerId $id): int;
}
