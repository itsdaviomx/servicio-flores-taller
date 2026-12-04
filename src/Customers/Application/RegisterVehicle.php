<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Shared\Application\IdGenerator;

/** Alta de un vehículo con ID asignado por el servidor (POST). */
final readonly class RegisterVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private CustomerRepository $customers,
        private IdGenerator $ids,
    ) {}

    public function handle(VehicleInput $input): VehicleId
    {
        [$ownerId, $details] = $input->parse();
        OwnerGuard::ensureExists($this->customers, $ownerId);

        $vehicle = Vehicle::register(VehicleId::fromString($this->ids->next()), $ownerId, $details);
        $this->vehicles->save($vehicle);

        return $vehicle->id();
    }
}
