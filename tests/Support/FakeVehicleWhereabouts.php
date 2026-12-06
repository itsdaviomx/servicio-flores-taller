<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\WorkOrders\Application\VehicleWhereabouts;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Qué carros están con un colaborador, para los casos de uso de órdenes. */
final class FakeVehicleWhereabouts implements VehicleWhereabouts
{
    /** @var array<string, string> orden => colaborador */
    private array $holders = [];

    public function sendTo(string $orderId, string $collaborator): self
    {
        $this->holders[$orderId] = $collaborator;

        return $this;
    }

    public function collaboratorHolding(WorkOrderId $id): ?string
    {
        return $this->holders[$id->toString()] ?? null;
    }
}
