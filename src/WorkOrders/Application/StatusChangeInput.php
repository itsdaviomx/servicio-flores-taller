<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

/** Cambio de etapa tal como llega. Sin `holdReason`, la orden sale de la espera. */
final readonly class StatusChangeInput
{
    public function __construct(
        public ?string $status = null,
        public ?string $holdReason = null,
        public ?string $note = null,
        public bool $visibleToCustomer = false,
    ) {}
}
