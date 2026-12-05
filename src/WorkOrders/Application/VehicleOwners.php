<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;

/** Puerto hacia el módulo de clientes: de quién es el carro que llega. */
interface VehicleOwners
{
    /** Dueño actual de un vehículo vigente; null si no existe o fue dado de baja. */
    public function ownerOf(VehicleId $vehicle): ?CustomerId;
}
