<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidState;

/** El cliente no admite la operación. HTTP 409. */
final class CustomerConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** La baja se lleva sus vehículos: no con un carro en el taller. */
    public static function hasOpenWorkOrders(int $count): self
    {
        return new self(sprintf(
            $count === 1
                ? 'Tiene %d orden abierta (suya o de uno de sus vehículos): entrégala o cancélala antes de dar de baja al cliente.'
                : 'Tiene %d órdenes abiertas (suyas o de sus vehículos): entrégalas o cancélalas antes de dar de baja al cliente.',
            $count,
        ), 'CUSTOMER_HAS_OPEN_WORK_ORDERS');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
