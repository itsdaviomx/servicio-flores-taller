<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Quotes\Application\VehicleOwners;

/** Adaptador: pregunta al módulo de clientes por su puerto, no por sus tablas. */
final readonly class ModuleVehicleOwners implements VehicleOwners
{
    public function __construct(private VehicleRepository $vehicles) {}

    public function ownerOf(VehicleId $vehicle): ?CustomerId
    {
        return $this->vehicles->find($vehicle)?->ownerId();
    }
}
