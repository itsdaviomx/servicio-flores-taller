<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Customers\Application\OpenWorkOrders;
use Workshop\Customers\Domain\CustomerId;

/** Cuántas órdenes abiertas tiene cada cliente, para los casos de uso de clientes. */
final class FakeOpenWorkOrders implements OpenWorkOrders
{
    /** @param  array<string, int>  $counts  cliente => órdenes abiertas */
    public function __construct(private readonly array $counts = []) {}

    public function countForCustomer(CustomerId $id): int
    {
        return $this->counts[$id->toString()] ?? 0;
    }
}
