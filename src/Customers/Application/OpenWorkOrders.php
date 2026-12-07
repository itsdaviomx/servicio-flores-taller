<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;

/** Puerto hacia el módulo de órdenes: ¿el cliente o el vehículo tienen trabajos en el taller? */
interface OpenWorkOrders
{
    /**
     * Órdenes abiertas a nombre del cliente o de alguno de sus vehículos
     * (uno que compró con una orden abierta a nombre del dueño anterior).
     */
    public function countForCustomer(CustomerId $id): int;

    /** Órdenes abiertas del vehículo, a nombre de quien sea. */
    public function countForVehicle(VehicleId $id): int;
}
