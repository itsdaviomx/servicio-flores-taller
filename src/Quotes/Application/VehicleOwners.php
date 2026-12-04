<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;

/** Puerto hacia el módulo de clientes: a quién se le cotiza un vehículo. */
interface VehicleOwners
{
    /** Dueño actual de un vehículo vigente; null si no existe o fue dado de baja. */
    public function ownerOf(VehicleId $vehicle): ?CustomerId;
}
