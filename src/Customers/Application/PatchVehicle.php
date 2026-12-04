<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleNotFound;
use Workshop\Customers\Domain\VehicleRepository;

/**
 * Actualización parcial (PATCH). Cambiar `customerId` transfiere el
 * vehículo a otro cliente: su historial se va con él.
 */
final readonly class PatchVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private CustomerRepository $customers,
    ) {}

    /** @param  array<string, mixed>  $changes */
    public function handle(VehicleId $id, array $changes): void
    {
        $vehicle = $this->vehicles->find($id) ?? throw VehicleNotFound::withId($id);

        [$ownerId, $details] = VehicleInput::fromVehicle($vehicle)->withChanges($changes)->parse();

        if (! $ownerId->equals($vehicle->ownerId())) {
            OwnerGuard::ensureExists($this->customers, $ownerId);
            $vehicle->transferTo($ownerId);
        }

        $vehicle->changeDetails($details);
        $this->vehicles->save($vehicle);
    }
}
