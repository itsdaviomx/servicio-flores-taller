<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleNotFound;
use Workshop\Customers\Domain\VehicleRepository;

/** Baja lógica de un vehículo. */
final readonly class DeleteVehicle
{
    public function __construct(private VehicleRepository $vehicles) {}

    public function handle(VehicleId $id): void
    {
        if ($this->vehicles->find($id) === null) {
            throw VehicleNotFound::withId($id);
        }

        $this->vehicles->delete($id);
    }
}
