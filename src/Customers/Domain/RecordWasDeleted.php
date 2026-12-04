<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidState;

/**
 * Un PUT con el ID de un registro dado de baja no lo revive en silencio:
 * reutilizar el ID mezclaría el historial de dos registros distintos.
 */
final class RecordWasDeleted extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    public static function customer(CustomerId $id): self
    {
        return new self(sprintf('El cliente %s fue dado de baja; su ID no se puede reutilizar.', $id->toString()), 'CUSTOMER_DELETED');
    }

    public static function vehicle(VehicleId $id): self
    {
        return new self(sprintf('El vehículo %s fue dado de baja; su ID no se puede reutilizar.', $id->toString()), 'VEHICLE_DELETED');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
