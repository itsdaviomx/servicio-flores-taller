<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\RecordWasDeleted;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleRepository;

/** Alta o reemplazo con ID generado por el cliente (PUT, idempotente). */
final readonly class PutVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private CustomerRepository $customers,
    ) {}

    /** @return bool true si se creó, false si se reemplazó */
    public function handle(VehicleId $id, VehicleInput $input): bool
    {
        [$ownerId, $details] = $input->parse();
        OwnerGuard::ensureExists($this->customers, $ownerId);

        $vehicle = $this->vehicles->find($id);

        if ($vehicle === null) {
            if ($this->vehicles->wasDeleted($id)) {
                throw RecordWasDeleted::vehicle($id);
            }

            $this->vehicles->save(Vehicle::register($id, $ownerId, $details));

            return true;
        }

        $vehicle->changeDetails($details);
        $vehicle->transferTo($ownerId);
        $this->vehicles->save($vehicle);

        return false;
    }
}
