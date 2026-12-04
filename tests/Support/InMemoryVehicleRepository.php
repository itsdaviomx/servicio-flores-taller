<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleRepository;

/** Doble en memoria de VehicleRepository. */
final class InMemoryVehicleRepository implements VehicleRepository
{
    /** @var array<string, Vehicle> */
    private array $active = [];

    /** @var array<string, Vehicle> */
    private array $deleted = [];

    public function find(VehicleId $id): ?Vehicle
    {
        $vehicle = $this->active[$id->toString()] ?? null;

        return $vehicle === null ? null : clone $vehicle;
    }

    public function wasDeleted(VehicleId $id): bool
    {
        return isset($this->deleted[$id->toString()]);
    }

    public function save(Vehicle $vehicle): void
    {
        $this->active[$vehicle->id()->toString()] = clone $vehicle;
    }

    public function delete(VehicleId $id): void
    {
        $key = $id->toString();

        if (isset($this->active[$key])) {
            $this->deleted[$key] = $this->active[$key];
            unset($this->active[$key]);
        }
    }

    public function deleteAllOwnedBy(CustomerId $ownerId): void
    {
        foreach ($this->active as $key => $vehicle) {
            if ($vehicle->ownerId()->equals($ownerId)) {
                $this->deleted[$key] = $vehicle;
                unset($this->active[$key]);
            }
        }
    }

    public function stored(string $id): ?Vehicle
    {
        return $this->active[$id] ?? null;
    }

    public function count(): int
    {
        return count($this->active);
    }
}
