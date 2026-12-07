<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidState;

/** El vehículo no admite la operación. HTTP 409. */
final class VehicleConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Darlo de baja con el carro en el taller dejaría la orden sin vehículo. */
    public static function hasOpenWorkOrders(int $count): self
    {
        return new self(sprintf(
            $count === 1
                ? 'Tiene %d orden abierta: entrégala o cancélala antes de dar de baja el vehículo.'
                : 'Tiene %d órdenes abiertas: entrégalas o cancélalas antes de dar de baja el vehículo.',
            $count,
        ), 'VEHICLE_HAS_OPEN_WORK_ORDERS');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
