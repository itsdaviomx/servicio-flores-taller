<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

final readonly class WorkOrderItemView
{
    public function __construct(
        public ?string $serviceId,
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public string $amount,
    ) {}
}
