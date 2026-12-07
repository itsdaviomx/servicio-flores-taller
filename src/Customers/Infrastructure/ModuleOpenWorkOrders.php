<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure;

use Workshop\Customers\Application\OpenWorkOrders;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/** Adaptador: pregunta al módulo de órdenes por su puerto, no por sus tablas. */
final readonly class ModuleOpenWorkOrders implements OpenWorkOrders
{
    public function __construct(private WorkOrderRepository $orders) {}

    public function countForCustomer(CustomerId $id): int
    {
        return $this->orders->countOpenForCustomer($id);
    }

    public function countForVehicle(VehicleId $id): int
    {
        return $this->orders->countOpenForVehicle($id);
    }
}
