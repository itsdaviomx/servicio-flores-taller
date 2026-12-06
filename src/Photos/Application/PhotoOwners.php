<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto hacia órdenes y cotizaciones: ¿existe y de qué vehículo es? */
interface PhotoOwners
{
    public function order(WorkOrderId $id): ?PhotoOwner;

    public function quote(QuoteId $id): ?PhotoOwner;
}
