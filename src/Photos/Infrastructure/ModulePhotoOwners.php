<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure;

use Workshop\Photos\Application\PhotoOwner;
use Workshop\Photos\Application\PhotoOwners;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/** Adaptador: pregunta a órdenes y cotizaciones por sus repositorios, no por sus tablas. */
final readonly class ModulePhotoOwners implements PhotoOwners
{
    public function __construct(
        private WorkOrderRepository $orders,
        private QuoteRepository $quotes,
    ) {}

    public function order(WorkOrderId $id): ?PhotoOwner
    {
        $order = $this->orders->find($id);

        return $order === null ? null : new PhotoOwner($id, $order->vehicleId());
    }

    public function quote(QuoteId $id): ?PhotoOwner
    {
        $quote = $this->quotes->find($id);

        return $quote === null ? null : new PhotoOwner($id, $quote->vehicleId());
    }
}
