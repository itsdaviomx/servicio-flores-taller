<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

/** Partida tal como llega, con los nombres de la API. */
final readonly class WorkOrderItemInput
{
    public function __construct(
        public ?string $serviceId = null,
        public ?string $description = null,
        public ?string $quantity = null,
        public ?string $unitPrice = null,
    ) {}
}
