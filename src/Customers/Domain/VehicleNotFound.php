<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\NotFound;

final class VehicleNotFound extends NotFound
{
    public static function withId(VehicleId $id): self
    {
        return new self(sprintf('No existe el vehículo %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'VEHICLE_NOT_FOUND';
    }
}
