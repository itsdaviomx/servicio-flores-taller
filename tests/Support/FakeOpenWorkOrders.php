<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Customers\Application\OpenWorkOrders;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;

/** Cuántas órdenes abiertas tiene cada cliente y vehículo, para los casos de uso de clientes. */
final class FakeOpenWorkOrders implements OpenWorkOrders
{
    /**
     * @param  array<string, int>  $customers  cliente => órdenes abiertas
     * @param  array<string, int>  $vehicles  vehículo => órdenes abiertas
     */
    public function __construct(
        private readonly array $customers = [],
        private readonly array $vehicles = [],
    ) {}

    public function countForCustomer(CustomerId $id): int
    {
        return $this->customers[$id->toString()] ?? 0;
    }

    public function countForVehicle(VehicleId $id): int
    {
        return $this->vehicles[$id->toString()] ?? 0;
    }
}
