<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

/**
 * Vehículo de un cliente. El historial (cotizaciones, órdenes, fotos) se
 * liga al vehículo, así que puede cambiar de dueño sin perderlo.
 */
final class Vehicle
{
    private function __construct(
        private readonly VehicleId $id,
        private CustomerId $ownerId,
        private VehicleDetails $details,
    ) {}

    public static function register(VehicleId $id, CustomerId $ownerId, VehicleDetails $details): self
    {
        return new self($id, $ownerId, $details);
    }

    public function changeDetails(VehicleDetails $details): void
    {
        $this->details = $details;
    }

    public function transferTo(CustomerId $newOwner): void
    {
        $this->ownerId = $newOwner;
    }

    public function id(): VehicleId
    {
        return $this->id;
    }

    public function ownerId(): CustomerId
    {
        return $this->ownerId;
    }

    public function details(): VehicleDetails
    {
        return $this->details;
    }
}
