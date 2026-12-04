<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\Plate;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleDetails;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleRepository;
use Workshop\Customers\Domain\Vin;

/** Adaptador: implementa el puerto VehicleRepository con Eloquent. */
final class EloquentVehicleRepository implements VehicleRepository
{
    public function find(VehicleId $id): ?Vehicle
    {
        $record = VehicleRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function wasDeleted(VehicleId $id): bool
    {
        return VehicleRecord::onlyTrashed()->whereKey($id->toString())->exists();
    }

    public function save(Vehicle $vehicle): void
    {
        $record = VehicleRecord::query()->find($vehicle->id()->toString()) ?? new VehicleRecord;
        $details = $vehicle->details();

        $record->id = $vehicle->id()->toString();
        $record->customer_id = $vehicle->ownerId()->toString();
        $record->make = $details->make;
        $record->model = $details->model;
        $record->year = $details->year;
        $record->color = $details->color;
        $record->paint_code = $details->paintCode;
        $record->plate = $details->plate?->toString();
        $record->vin = $details->vin?->toString();
        $record->notes = $details->notes;
        $record->save();
    }

    public function delete(VehicleId $id): void
    {
        VehicleRecord::query()->whereKey($id->toString())->delete();
    }

    public function deleteAllOwnedBy(CustomerId $ownerId): void
    {
        VehicleRecord::query()->where('customer_id', $ownerId->toString())->delete();
    }

    private function toDomain(VehicleRecord $record): Vehicle
    {
        return Vehicle::register(
            VehicleId::fromString($record->id),
            CustomerId::fromString($record->customer_id),
            new VehicleDetails(
                $record->make,
                $record->model,
                $record->year,
                $record->color,
                $record->paint_code,
                Plate::fromNullable($record->plate),
                Vin::fromNullable($record->vin),
                $record->notes,
            ),
        );
    }
}
