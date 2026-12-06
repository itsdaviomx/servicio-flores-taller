<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Collaborators\Application\AssignableOrder;
use Workshop\Collaborators\Application\AssignableOrders;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Órdenes que pueden (o no) recibir asignaciones, para los casos de uso de colaboradores. */
final class FakeAssignableOrders implements AssignableOrders
{
    /** @var array<string, AssignableOrder> */
    private array $orders = [];

    public function add(string $id, string $number, ?string $closedAs = null): self
    {
        $this->orders[$id] = new AssignableOrder(WorkOrderId::fromString($id), $number, $closedAs !== null, $closedAs ?? 'Pintura');

        return $this;
    }

    public function find(WorkOrderId $id): ?AssignableOrder
    {
        return $this->orders[$id->toString()] ?? null;
    }
}
