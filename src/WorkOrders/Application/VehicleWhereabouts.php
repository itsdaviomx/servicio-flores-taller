<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto: ¿el carro de la orden está fuera, con un colaborador? */
interface VehicleWhereabouts
{
    /** Nombre del colaborador que tiene el carro, o null si está en el taller. */
    public function collaboratorHolding(WorkOrderId $id): ?string;
}
