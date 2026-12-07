<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\StatusChange;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNumber;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * Doble en memoria de WorkOrderRepository, con el mismo control de versión
 * que la base: guardar sube la versión y rechaza una versión vieja.
 */
final class InMemoryWorkOrderRepository implements WorkOrderRepository
{
    /** @var array<string, WorkOrder> */
    private array $orders = [];

    /** @var array<string, list<StatusChange>> historial guardado por orden */
    private array $history = [];

    public function find(WorkOrderId $id): ?WorkOrder
    {
        $order = $this->orders[$id->toString()] ?? null;

        return $order === null ? null : clone $order;
    }

    public function numberForQuote(QuoteId $quoteId): ?WorkOrderNumber
    {
        foreach ($this->orders as $order) {
            if ($order->quoteId()?->equals($quoteId) === true) {
                return $order->number();
            }
        }

        return null;
    }

    /** Sin vehículos en memoria: solo las que están a nombre del cliente. */
    public function countOpenForCustomer(CustomerId $customerId): int
    {
        return count(array_filter(
            $this->orders,
            fn (WorkOrder $order): bool => $order->customerId()->equals($customerId) && ! $order->status()->isClosed(),
        ));
    }

    public function countOpenForVehicle(VehicleId $vehicleId): int
    {
        return count(array_filter(
            $this->orders,
            fn (WorkOrder $order): bool => $order->vehicleId()->equals($vehicleId) && ! $order->status()->isClosed(),
        ));
    }

    public function save(WorkOrder $order): void
    {
        $key = $order->id()->toString();
        $stored = $this->orders[$key] ?? null;

        if ($stored !== null && $stored->version() !== $order->version()) {
            throw VersionConflict::on('La orden', $order->version(), $stored->version());
        }

        foreach ($order->newStatusChanges() as $change) {
            $this->history[$key][] = $change;
        }

        $this->orders[$key] = WorkOrder::restore(
            $order->id(),
            $order->number(),
            $order->quoteId(),
            $order->customerId(),
            $order->vehicleId(),
            $order->status(),
            $order->holdReason(),
            $order->receivedAt(),
            $order->deliveredAt(),
            $order->details(),
            $order->items(),
            $stored === null ? $order->version() : $order->version() + 1,
        );
    }

    /** Guarda tal cual (por ejemplo, una orden ya entregada). */
    public function put(WorkOrder $order): void
    {
        $this->orders[$order->id()->toString()] = $order;
    }

    public function stored(string $id): ?WorkOrder
    {
        return $this->orders[$id] ?? null;
    }

    /** @return list<StatusChange> */
    public function history(string $id): array
    {
        return $this->history[$id] ?? [];
    }

    public function count(): int
    {
        return count($this->orders);
    }
}
