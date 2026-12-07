<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Lo que abre un link: una cotización o una orden. El portal muestra el
 * trabajo completo: una cotización con su orden si ya llegó el carro, y una
 * orden con la cotización de la que salió.
 */
final readonly class PortalJob
{
    private function __construct(
        public ?QuoteId $quoteId,
        public ?WorkOrderId $workOrderId,
    ) {}

    public static function quote(QuoteId $id): self
    {
        return new self($id, null);
    }

    public static function order(WorkOrderId $id): self
    {
        return new self(null, $id);
    }
}
