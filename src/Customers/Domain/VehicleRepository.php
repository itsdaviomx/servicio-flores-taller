<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

/** Puerto de salida: persistencia de vehículos. */
interface VehicleRepository
{
    /** Vehículo activo, o null si no existe o fue dado de baja. */
    public function find(VehicleId $id): ?Vehicle;

    /** Existió y fue dado de baja. */
    public function wasDeleted(VehicleId $id): bool;

    /** Alta o actualización. */
    public function save(Vehicle $vehicle): void;

    /** Baja lógica. */
    public function delete(VehicleId $id): void;

    /** Baja lógica de todos los vehículos de un cliente. */
    public function deleteAllOwnedBy(CustomerId $ownerId): void;
}
