<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

/** Alta de una orden sin cotización: vehículo, recepción y, opcionalmente, partidas. */
final readonly class WorkOrderInput
{
    /** @param  list<WorkOrderItemInput>  $items */
    public function __construct(
        public ?string $vehicleId = null,
        public WorkOrderDetailsInput $details = new WorkOrderDetailsInput,
        public array $items = [],
    ) {}
}
