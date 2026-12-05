<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Domain\WorkOrderItem;

/** Cotización vista desde las órdenes: si se aceptó, a quién y qué partidas copiar. */
final readonly class QuoteToConvert
{
    /**
     * @param  string  $status  estado como se muestra ("Borrador"), para el mensaje si no está aceptada
     * @param  list<WorkOrderItem>  $items
     */
    public function __construct(
        public QuoteId $id,
        public bool $accepted,
        public string $status,
        public CustomerId $customerId,
        public VehicleId $vehicleId,
        public array $items,
        public Money $discount,
    ) {}
}
